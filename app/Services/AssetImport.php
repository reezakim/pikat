<?php

namespace App\Services;

use App\Enums\ConditionStatus;
use App\Enums\OperationalStatus;
use App\Exceptions\WorkflowException;
use App\Models\Asset;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Support\PohonLokasi;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Impor aset. Atomik, dan setiap (source_reference, unit_ke) hanya dibuat sekali.
 *
 * Nomor inventaris ditentukan di dalam transaksi berkunci, jadi dua impor bersamaan tidak memakai nomor yang sama.
 */
class AssetImport
{
    public const COLUMNS = [
        'inventory_number', 'catalog_name', 'category', 'manufacturer', 'specification', 'year_acquired', 'location', 'serial_number',
        'condition_status', 'operational_status', 'source_reference', 'notes', 'perlu_verifikasi', 'unit_ke',
    ];

    private const REQUIRED = [
        'catalog_name' => 'nama', 'category' => 'kategori', 'location' => 'lokasi', 'source_reference' => 'source_reference', 'unit_ke' => 'unit_ke',
    ];

    private const CONDITIONS = [ConditionStatus::Good, ConditionStatus::Fair, ConditionStatus::Damaged];

    private const STATUSES = [OperationalStatus::Ready, OperationalStatus::PermanentPlacement, OperationalStatus::Unusable];

    public function __construct(private AuditLogger $audit) {}

    /**
     * Hanya membaca.
     *
     * @param  list<array{line: int, values: array<string, string>, raw: array<string, string>, error: ?string}>  $rows
     * @return array{rows: list<array<string, mixed>>, codes: array<string, string>, categories: array<string, string>, locations: list<string>, manufacturers: list<string>, items: int}
     *         codes dan categories berisi [nama => kode], categories hanya yang akan dibuat
     */
    public function plan(array $rows): array
    {
        $masters = $this->masters();
        $recorded = $this->recordedUnits($rows);
        $usedNumbers = Asset::query()->pluck('id', 'inventory_number')->all();
        $fileNumbers = array_count_values(array_filter(array_map($this->number(...), $rows), fn (string $number): bool => $number !== ''));
        $fileUnits = array_count_values(array_map($this->unitKey(...), $rows));
        $new = ['categories' => [], 'locations' => [], 'manufacturers' => []];
        $items = [];
        $plan = [];

        foreach ($rows as $row) {
            $values = $row['values'];
            $entry = [
                'line' => $row['line'],
                'name' => $values['catalog_name'],
                'number' => $this->number($row),
                'status' => 'error',
                'reason' => $row['error'] ?? $this->invalid($row, $fileUnits),
            ];

            if ($entry['reason'] === null && isset($recorded[$this->unitKey($row)])) {
                $plan[] = [...$entry, 'status' => 'exists', 'number' => $recorded[$this->unitKey($row)]];

                continue;
            }

            $entry['reason'] ??= match (true) {
                $entry['number'] !== '' && $fileNumbers[$entry['number']] > 1 => 'nomor inventaris ganda di berkas',
                $entry['number'] !== '' && isset($usedNumbers[$entry['number']]) => 'nomor inventaris sudah dipakai aset lain',
                default => null,
            };
            $location = $this->path($values['location']);
            $entry['reason'] ??= $this->masterError($masters['categories'], $values['category'], 'kategori')
                ?? $this->masterError($masters['locations'], $location, 'lokasi')
                ?? $this->matchItem($values, $masters, $items);

            if ($entry['reason'] !== null) {
                $plan[] = $entry;

                continue;
            }

            foreach ([
                ['categories', $values['category']], ['locations', $location], ['manufacturers', $values['manufacturer']],
            ] as [$kind, $name]) {
                if ($name !== '' && ! isset($masters[$kind][$name])) {
                    $new[$kind][$name] = true;
                }
            }

            $plan[] = [
                ...$entry,
                'status' => 'new',
                'category' => $values['category'],
                'location' => $location,
                'manufacturer' => $values['manufacturer'],
                'specification' => $values['specification'],
                'period' => $values['year_acquired'] === '' ? null : $values['year_acquired'],
                'condition' => ConditionStatus::from($values['condition_status']),
                'operational' => OperationalStatus::from($values['operational_status']),
                // Apa adanya, termasuk spasinya.
                'reference' => $row['raw']['source_reference'],
                'notes' => $row['raw']['notes'] === '' ? null : $row['raw']['notes'],
                'verify' => mb_strtolower($values['perlu_verifikasi']) === 'ya',
                'unit' => (int) $values['unit_ke'],
            ];
        }

        $codes = $this->codes($plan, $masters['categories']);

        return [
            'rows' => $this->assignNumbers($plan, $codes, $usedNumbers),
            'codes' => $codes,
            'categories' => array_intersect_key($codes, $new['categories']),
            'locations' => array_map(strval(...), array_keys($new['locations'])),
            'manufacturers' => array_map(strval(...), array_keys($new['manufacturers'])),
            'items' => count(array_filter($items, fn (array $item): bool => $item['id'] === null)),
        ];
    }

    /**
     * @param  list<array{line: int, values: array<string, string>, raw: array<string, string>, error: ?string}>  $rows
     * @return array{created: int, catalog_created: int, skipped: int}
     */
    public function commit(array $rows, bool $createMasters, string $actor): array
    {
        return DB::transaction(function () use ($rows, $createMasters, $actor): array {
            DB::select("SELECT pg_advisory_xact_lock(hashtext('pikat:impor-aset'))");

            // Direncanakan ulang di bawah kunci, supaya nomor dan master yang dipakai adalah keadaan terbaru.
            $plan = $this->plan($rows);
            $entries = collect($plan['rows']);

            if ($entries->contains('status', 'error')) {
                throw new WorkflowException('Masih ada galat, tidak ada yang ditulis.');
            }

            if (! $createMasters && [...$plan['categories'], ...$plan['locations'], ...$plan['manufacturers']] !== []) {
                throw new WorkflowException('Ada kategori, lokasi, atau merek yang belum ada. Tambahkan --buat-kategori untuk membuatnya.');
            }

            $new = $entries->where('status', 'new');
            $result = ['created' => $new->count(), 'catalog_created' => $plan['items'], 'skipped' => $entries->where('status', 'exists')->count()];

            if ($new->isEmpty()) {
                return $result;
            }

            $categories = $this->ensureCategories($plan['codes']);
            $locations = $this->ensureLocations($new->pluck('location')->unique()->all());
            $manufacturers = [];
            $items = [];

            foreach ($new as $row) {
                $manufacturer = null;

                if ($row['manufacturer'] !== '') {
                    $manufacturer = $manufacturers[$row['manufacturer']] ??= Manufacturer::query()->firstOrCreate(['name' => $row['manufacturer']])->id;
                }

                $specification = $row['specification'] === '' ? null : $row['specification'];
                $key = $this->itemKey($row['name'], $row['manufacturer'], $row['specification']);

                $items[$key] ??= (CatalogItem::query()->sameKind($row['name'], $manufacturer, $specification)->first()
                    ?? CatalogItem::create([
                        'name' => $row['name'],
                        'category_id' => $categories[$row['category']],
                        'manufacturer_id' => $manufacturer,
                        'specification' => $specification,
                    ]))->id;

                (new Asset)->forceFill([
                    'catalog_item_id' => $items[$key],
                    'location_id' => $locations[$row['location']],
                    'inventory_number' => $row['number'],
                    'serial_number' => null,
                    'condition_status' => $row['condition'],
                    'operational_status' => $row['operational'],
                    'acquired_period' => $row['period'],
                    'source_reference' => $row['reference'],
                    'source_unit' => $row['unit'],
                    'notes' => $row['notes'],
                    'needs_verification' => $row['verify'],
                    'is_active' => true,
                ])->save();
            }

            $this->audit->record('asset.imported', 'assets', null, null, ['actor' => $actor, ...$result]);

            return $result;
        });
    }

    /**
     * @param  array{values: array<string, string>, raw: array<string, string>}  $row
     * @param  array<string, int>  $fileUnits
     */
    private function invalid(array $row, array $fileUnits): ?string
    {
        $values = $row['values'];

        foreach (self::REQUIRED as $column => $label) {
            if ($values[$column] === '') {
                return "{$label} kosong";
            }
        }

        foreach (['catalog_name', 'category', 'manufacturer', 'year_acquired', 'inventory_number', 'source_reference'] as $column) {
            if (mb_strlen($row['raw'][$column]) > 255) {
                return "{$column} lebih dari 255 karakter";
            }
        }

        foreach (explode('>', $values['location']) as $part) {
            if (trim($part) === '' || mb_strlen(trim($part)) > 255) {
                return 'lokasi tidak lengkap, tulis seperti "Induk > Anak"';
            }
        }

        $condition = ConditionStatus::tryFrom($values['condition_status']);
        $status = OperationalStatus::tryFrom($values['operational_status']);

        return match (true) {
            $values['serial_number'] !== '' => 'serial_number harus kosong',
            ! in_array($condition, self::CONDITIONS, true) => "kondisi \"{$values['condition_status']}\" tidak dikenal, pakai good, fair, atau damaged",
            ! in_array($status, self::STATUSES, true) => "operational_status \"{$values['operational_status']}\" tidak dikenal, pakai ready, permanent_placement, atau unusable",
            $condition === ConditionStatus::Damaged && $status === OperationalStatus::Ready => 'damaged tidak boleh berstatus ready',
            ! in_array(mb_strtolower($values['perlu_verifikasi']), ['ya', 'tidak'], true) => 'perlu_verifikasi harus ya atau tidak',
            preg_match('/\A[1-9][0-9]{0,5}\z/', $values['unit_ke']) !== 1 => 'unit_ke harus bilangan bulat mulai dari 1',
            $fileUnits[$this->unitKey($row)] > 1 => 'source_reference dan unit_ke ganda di berkas',
            default => null,
        };
    }

    /**
     * Jenis katalog menurut nama, merek, dan spesifikasi, termasuk yang muncul di baris sebelumnya.
     *
     * @param  array<string, string>  $values
     * @param  array<string, array<string, mixed>>  $masters
     * @param  array<string, array{id: ?int, category: string}>  $items
     */
    private function matchItem(array $values, array $masters, array &$items): ?string
    {
        $key = $this->itemKey($values['catalog_name'], $values['manufacturer'], $values['specification']);

        if (! isset($items[$key])) {
            $manufacturer = $values['manufacturer'] === '' ? null : ($masters['manufacturers'][$values['manufacturer']][0]['id'] ?? false);
            // Merek yang belum ada berarti jenisnya pasti belum ada.
            $found = $manufacturer === false
                ? collect()
                : CatalogItem::query()->with('category')->sameKind($values['catalog_name'], $manufacturer, $values['specification'])->get();
            $item = $found->first();

            $error = match (true) {
                $found->count() > 1 => 'ada beberapa jenis katalog dengan nama, merek, dan spesifikasi ini',
                $item?->is_consumable === true => 'jenis ini sudah tercatat sebagai barang habis pakai',
                $item?->is_active === false => 'jenis ini sudah diarsipkan',
                default => null,
            };

            if ($error !== null) {
                return $error;
            }

            $items[$key] = ['id' => $item?->id, 'category' => $item?->category->name ?? $values['category']];
        }

        return $items[$key]['category'] === $values['category'] ? null : "kategori berbeda dengan jenis yang sama ({$items[$key]['category']})";
    }

    /**
     * Nomor otomatis melanjutkan yang tertinggi dengan kode kategori itu, di database maupun di berkas.
     *
     * @param  list<array<string, mixed>>  $plan
     * @param  array<string, string>  $codes
     * @param  array<array-key, int>  $usedNumbers
     * @return list<array<string, mixed>>
     */
    private function assignNumbers(array $plan, array $codes, array $usedNumbers): array
    {
        $highest = [];

        foreach ([...array_map(strval(...), array_keys($usedNumbers)), ...array_column($plan, 'number')] as $number) {
            if (preg_match('/\APIKAT-([A-Z0-9]+)-([0-9]{1,9})\z/', $number, $match) === 1) {
                $highest[$match[1]] = max($highest[$match[1]] ?? 0, (int) $match[2]);
            }
        }

        foreach ($plan as &$row) {
            if ($row['status'] === 'new' && $row['number'] === '') {
                $code = $codes[$row['category']];
                $highest[$code] = ($highest[$code] ?? 0) + 1;
                $row['number'] = sprintf('PIKAT-%s-%03d', $code, $highest[$code]);
            }
        }

        unset($row);

        return $plan;
    }

    /**
     * Kode tiap kategori yang dipakai: kolom kode, lalu kode dari nomor yang sudah ada, lalu huruf awal nama.
     *
     * @param  list<array<string, mixed>>  $plan
     * @param  array<string, list<array{id: int, code: ?string, active: bool}>>  $categories
     * @return array<string, string>
     */
    private function codes(array $plan, array $categories): array
    {
        $names = array_unique(array_map(strval(...), array_column(array_filter($plan, fn (array $row): bool => $row['status'] === 'new'), 'category')));
        // Termasuk kode dari nomor yang tertulis di berkas, supaya kategori lain tidak memakainya.
        $taken = array_fill_keys(Category::query()->whereNotNull('code')->pluck('code')->all(), true);
        $observed = [];

        foreach (DB::table('assets')->join('catalog_items', 'catalog_items.id', '=', 'assets.catalog_item_id')
            ->whereRaw("assets.inventory_number ~ '^PIKAT-[A-Z0-9]{1,10}-[0-9]+$'")
            ->selectRaw("DISTINCT catalog_items.category_id AS kategori, split_part(assets.inventory_number, '-', 2) AS kode")->get() as $row) {
            $observed[$row->kategori][] = $row->kode;
        }

        $owners = [];

        foreach ($observed as $categoryId => $found) {
            foreach ($found as $code) {
                $owners[$code][] = $categoryId;
            }
        }

        foreach ($plan as $row) {
            if ($row['status'] === 'new' && preg_match('/\APIKAT-([A-Z0-9]+)-[0-9]+\z/', $row['number'], $match) === 1) {
                $taken[$match[1]] ??= true;
            }
        }

        $codes = [];

        foreach ($names as $name) {
            $category = $categories[$name][0] ?? null;

            if ($category !== null) {
                $seen = $observed[$category['id']] ?? [];
                // Dipakai hanya bila tidak mendua: satu kode, dan hanya kategori ini yang memakainya.
                $codes[$name] = $category['code'] ?? (count($seen) === 1 && count($owners[$seen[0]]) === 1 ? $seen[0] : null);
            }
        }

        $codes = array_filter($codes);
        $taken += array_fill_keys(array_map(strval(...), array_keys($owners)), true) + array_fill_keys($codes, true);

        foreach ($names as $name) {
            if (! isset($codes[$name])) {
                $codes[$name] = $this->freshCode($name, $taken);
                $taken[$codes[$name]] = true;
            }
        }

        return $codes;
    }

    /** @param  array<array-key, bool>  $taken */
    private function freshCode(string $name, array $taken): string
    {
        $letters = preg_replace('/[^A-Z0-9]/', '', Str::upper(Str::ascii($name))) ?: 'KAT';

        for ($length = 3; $length <= min(6, strlen($letters)); $length++) {
            if (! isset($taken[substr($letters, 0, $length)])) {
                return substr($letters, 0, $length);
            }
        }

        // Nama pendek, atau semua awalannya sudah dipakai.
        $base = substr($letters, 0, 3);

        if (! isset($taken[$base])) {
            return $base;
        }

        for ($number = 2; isset($taken[$base.$number]); $number++);

        return $base.$number;
    }

    /** @return array<string, array<string, list<array<string, mixed>>>> */
    private function masters(): array
    {
        $pohon = new PohonLokasi;
        $active = array_flip($pohon->aktif());

        return [
            'categories' => Category::query()->get(['id', 'name', 'code', 'is_active'])->groupBy('name')
                ->map(fn ($group) => $group->map(fn (Category $category): array => [
                    'id' => $category->id, 'code' => $category->code, 'active' => $category->is_active,
                ])->all())->all(),
            'locations' => collect($pohon->urut())->groupBy(fn (int $id): string => $pohon->nama($id))
                ->map(fn ($ids) => $ids->map(fn (int $id): array => ['id' => $id, 'active' => isset($active[$id])])->all())->all(),
            'manufacturers' => Manufacturer::query()->get(['id', 'name'])->groupBy('name')
                ->map(fn ($group) => $group->map(fn (Manufacturer $manufacturer): array => ['id' => $manufacturer->id, 'active' => true])->all())->all(),
        ];
    }

    /** @param  array<string, list<array<string, mixed>>>  $master */
    private function masterError(array $master, string $name, string $label): ?string
    {
        $found = $master[$name] ?? [];

        return match (true) {
            count($found) > 1 => "{$label} \"{$name}\" ada lebih dari satu di data master",
            $found !== [] && ! $found[0]['active'] => "{$label} \"{$name}\" sudah diarsipkan",
            default => null,
        };
    }

    /**
     * Membuat kategori baru dan menyimpan kode yang dipakai.
     *
     * @param  array<string, string>  $codes
     * @return array<string, int>
     */
    private function ensureCategories(array $codes): array
    {
        $ids = [];

        foreach ($codes as $name => $code) {
            $category = Category::query()->firstOrCreate(['name' => (string) $name]);

            if ($category->code === null) {
                $category->update(['code' => $code]);
            }

            $ids[$name] = $category->id;
        }

        return $ids;
    }

    /**
     * @param  array<int, string>  $paths
     * @return array<string, int>
     */
    private function ensureLocations(array $paths): array
    {
        $ids = [];

        foreach ($paths as $path) {
            $parent = null;

            foreach (explode(' > ', $path) as $name) {
                $parent = Location::query()->firstOrCreate(['name' => $name, 'parent_id' => $parent])->id;
            }

            $ids[$path] = $parent;
        }

        return $ids;
    }

    /**
     * @param  list<array{values: array<string, string>, raw: array<string, string>}>  $rows
     * @return array<string, string> [kunci unit => nomor inventaris]
     */
    private function recordedUnits(array $rows): array
    {
        $references = array_values(array_unique(array_map(fn (array $row): string => $row['raw']['source_reference'], $rows)));

        return Asset::query()->toBase()->whereIn('source_reference', $references)->whereNotNull('source_unit')
            ->get(['source_reference', 'source_unit', 'inventory_number'])
            ->mapWithKeys(fn ($asset): array => [$this->key($asset->source_reference, (string) $asset->source_unit) => $asset->inventory_number])
            ->all();
    }

    /** @param  array{values: array<string, string>, raw: array<string, string>}  $row */
    private function unitKey(array $row): string
    {
        return $this->key($row['raw']['source_reference'], $row['values']['unit_ke']);
    }

    private function key(string $reference, string $unit): string
    {
        return $reference."\n".$unit;
    }

    private function itemKey(string $name, string $manufacturer, string $specification): string
    {
        return implode("\n", [$name, $manufacturer, $specification]);
    }

    /** @param  array{raw: array<string, string>}  $row */
    private function number(array $row): string
    {
        return trim($row['raw']['inventory_number']);
    }

    /** Menyeragamkan spasi di sekitar tanda ">". */
    private function path(string $location): string
    {
        return implode(' > ', array_map(trim(...), explode('>', $location)));
    }
}
