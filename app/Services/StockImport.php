<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Enums\TrackingMode;
use App\Exceptions\WorkflowException;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Support\PohonLokasi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Impor stok awal. Atomik, dan setiap source_reference hanya dikenakan sekali.
 *
 * Kategori, merek, dan lokasi harus sudah ada di data master (BR-005). Yang dibuat hanya jenis katalog habis pakai.
 */
class StockImport
{
    public const COLUMNS = [
        'nama', 'merek', 'spesifikasi', 'banyak', 'satuan', 'keterangan_kemasan', 'tahun', 'kategori', 'lokasi', 'source_reference',
    ];

    private const REQUIRED = ['nama', 'banyak', 'satuan', 'kategori', 'source_reference'];

    public function __construct(private StockService $stock, private AuditLogger $audit) {}

    /**
     * Hanya membaca. Tiap baris berstatus new, exists, atau error.
     *
     * @param  list<array{line: int, values: array<string, string>, raw: array<string, string>, error: ?string}>  $rows
     * @return list<array<string, mixed>>
     */
    public function plan(array $rows): array
    {
        $references = array_count_values(array_filter(
            array_map(fn (array $row): string => $row['values']['source_reference'], $rows),
            fn (string $reference): bool => $reference !== '',
        ));
        $recorded = StockMovement::query()->where('type', StockMovementType::Initial)
            ->whereIn('source_reference', array_map(strval(...), array_keys($references)))->pluck('quantity', 'source_reference');
        $masters = [
            'kategori' => Category::query()->where('is_active', true)->get(['id', 'name'])->groupBy('name')->map->pluck('id'),
            'merek' => Manufacturer::query()->get(['id', 'name'])->groupBy('name')->map->pluck('id'),
            'lokasi' => $this->locations(),
        ];
        $planned = [];

        return array_map(function (array $row) use ($references, $recorded, $masters, &$planned): array {
            $values = $row['values'];
            $plan = [
                'line' => $row['line'],
                'name' => $values['nama'],
                'quantity' => null,
                'unit' => $values['satuan'],
                // Apa adanya, termasuk spasinya.
                'unit_note' => trim($row['raw']['keterangan_kemasan']) === '' ? null : $row['raw']['keterangan_kemasan'],
                'reference' => $values['source_reference'],
                'period' => $values['tahun'] === '' ? null : $values['tahun'],
                'status' => 'error',
                'reason' => $row['error'] ?? $this->invalid($values, $references),
                'creates_item' => false,
            ];

            if ($plan['reason'] !== null) {
                return $plan;
            }

            $plan['quantity'] = (int) $values['banyak'];

            if ($recorded->has($values['source_reference'])) {
                $plan['status'] = 'exists';
                $plan['recorded'] = (int) $recorded[$values['source_reference']];

                return $plan;
            }

            foreach ($masters as $column => $ids) {
                [$plan[$column], $plan['reason']] = $this->master($column, $values[$column], $ids);

                if ($plan['reason'] !== null) {
                    return $plan;
                }
            }

            $plan['specification'] = $values['spesifikasi'] === '' ? null : $values['spesifikasi'];
            [$plan['creates_item'], $plan['reason']] = $this->matchItem($plan, $planned);
            $plan['status'] = $plan['reason'] === null ? 'new' : 'error';

            return $plan;
        }, $rows);
    }

    /**
     * @param  list<array<string, mixed>>  $plan
     * @return array{created: int, items: int, skipped: int}
     */
    public function commit(array $plan, string $actor): array
    {
        $plan = collect($plan);

        if ($plan->contains('status', 'error')) {
            throw new WorkflowException('Masih ada galat, tidak ada yang ditulis.');
        }

        $new = $plan->where('status', 'new');
        $result = [
            'created' => $new->count(),
            'items' => $new->where('creates_item', true)->count(),
            'skipped' => $plan->where('status', 'exists')->count(),
        ];

        if ($new->isEmpty()) {
            return $result;
        }

        // Impor lain yang bersamaan ditangkap indeks unik source_reference dan membatalkan semuanya.
        DB::transaction(function () use ($new, $actor, $result): void {
            $items = $new->map(fn (array $row): int => $this->itemFor($row));
            $balances = $this->stock->lock($items->unique()->all());

            foreach ($new as $index => $row) {
                $this->stock->post($balances[$items[$index]], StockMovementType::Initial, $row['quantity'], null, [
                    'source_reference' => $row['reference'],
                    'acquired_period' => $row['period'],
                ]);
            }

            $this->audit->record('stock.imported', 'stock_movements', null, null, ['actor' => $actor, ...$result]);
        });

        return $result;
    }

    /**
     * @param  array<string, string>  $values
     * @param  array<array-key, int>  $references
     */
    private function invalid(array $values, array $references): ?string
    {
        foreach (self::REQUIRED as $column) {
            if ($values[$column] === '') {
                return "{$column} kosong";
            }
        }

        foreach (['nama', 'satuan', 'keterangan_kemasan', 'tahun', 'source_reference'] as $column) {
            if (mb_strlen($values[$column]) > 255) {
                return "{$column} lebih dari 255 karakter";
            }
        }

        return match (true) {
            preg_match('/\A[0-9]+\z/', $values['banyak']) !== 1 => 'banyak harus bilangan bulat mulai dari 0, tanpa titik, koma, atau satuan',
            strlen(ltrim($values['banyak'], '0')) > 7 || (int) $values['banyak'] > StockService::MAX => 'banyak terlalu besar',
            $references[$values['source_reference']] > 1 => 'source_reference ganda di berkas',
            default => null,
        };
    }

    /**
     * @param  Collection<string, Collection<int, int>>  $ids
     * @return array{?int, ?string}
     */
    private function master(string $column, string $name, Collection $ids): array
    {
        if ($name === '') {
            return [null, null];
        }

        $found = $ids->get($name, collect());

        return match (true) {
            $found->isEmpty() => [null, "{$column} \"{$name}\" belum ada di data master"],
            $found->count() > 1 => [null, "{$column} \"{$name}\" ada lebih dari satu di data master"],
            default => [(int) $found->first(), null],
        };
    }

    /**
     * Mencocokkan jenis katalog menurut nama, merek, dan spesifikasi, juga dengan baris sebelumnya di berkas.
     *
     * @param  array<string, mixed>  $plan
     * @param  array<string, array<string, mixed>>  $planned
     * @return array{bool, ?string} [jenis baru, alasan galat]
     */
    private function matchItem(array $plan, array &$planned): array
    {
        $key = json_encode([$plan['name'], $plan['merek'], $plan['specification']]);
        $wanted = ['kategori' => $plan['kategori'], 'satuan' => $plan['unit'], 'keterangan_kemasan' => $plan['unit_note'], 'lokasi' => $plan['lokasi']];
        $first = ! isset($planned[$key]);

        if ($first) {
            $items = $this->sameItems($plan)->with('stockBalance')->withCount('assets')->get();
            $item = $items->first();

            if ($items->count() > 1) {
                return [false, 'ada beberapa jenis katalog dengan nama, merek, dan spesifikasi ini'];
            }

            if ($item !== null && (! $item->is_consumable || $item->tracking_mode !== TrackingMode::Quantity || $item->assets_count > 0)) {
                return [false, 'jenis ini sudah tercatat sebagai barang pinjaman'];
            }

            if ($item !== null && ! $item->is_active) {
                return [false, 'jenis ini sudah diarsipkan'];
            }

            $planned[$key] = $item === null ? $wanted : [
                'kategori' => $item->category_id,
                'satuan' => $item->stockBalance === null ? $wanted['satuan'] : $item->stockBalance->unit,
                'keterangan_kemasan' => $item->stockBalance === null ? $wanted['keterangan_kemasan'] : $item->stockBalance->unit_note,
                'lokasi' => $item->stockBalance === null ? $wanted['lokasi'] : $item->stockBalance->location_id,
            ];
        }

        foreach ($wanted as $column => $value) {
            if ($planned[$key][$column] !== $value) {
                return [false, "{$column} berbeda dengan yang sudah tercatat untuk jenis ini"];
            }
        }

        return [$first && ($items ?? collect())->isEmpty(), null];
    }

    /** @param  array<string, mixed>  $row */
    private function itemFor(array $row): int
    {
        $item = $this->sameItems($row)->first() ?? CatalogItem::create([
            'name' => $row['name'],
            'manufacturer_id' => $row['merek'],
            'specification' => $row['specification'],
            'category_id' => $row['kategori'],
            'tracking_mode' => TrackingMode::Quantity,
            'unit' => $row['unit'],
            'is_consumable' => true,
            'is_returnable' => false,
        ]);

        StockBalance::query()->firstOrCreate(['catalog_item_id' => $item->id], [
            'location_id' => $row['lokasi'],
            'unit' => $row['unit'],
            'unit_note' => $row['unit_note'],
        ]);

        return $item->id;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return Builder<CatalogItem>
     */
    private function sameItems(array $row): Builder
    {
        return CatalogItem::query()->sameKind($row['name'], $row['merek'], $row['specification']);
    }

    /** @return Collection<string, Collection<int, int>> nama lengkap, misal "Area TKJ > R. Toolman" */
    private function locations(): Collection
    {
        $pohon = new PohonLokasi;

        return collect($pohon->aktif())->groupBy(fn (int $id): string => $pohon->nama($id));
    }
}
