<?php

namespace App\Services;

use App\Enums\ConditionStatus;
use App\Enums\OperationalStatus;
use App\Models\CatalogItem;
use App\Models\User;
use App\Support\Kunci;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * Izin "boleh untuk siswa" (is_borrowable): dari berkas untuk seluruh katalog, atau massal dari menu Katalog.
 *
 * Yang diubah hanya izin mengajukan. Pinjaman dan permintaan yang sudah berjalan tetap diproses sampai selesai.
 */
class StudentAccess
{
    public const COLUMNS = ['kelompok', 'barang', 'pabrikan', 'model', 'spesifikasi', 'izin', 'maks_unit', 'kelengkapan'];

    public const LOAN = 'pinjam';

    public const REQUEST = 'minta';

    public function __construct(private AssetImport $import, private AuditLogger $audit) {}

    /**
     * Yang cocok dengan berkas dibuka, semua jenis lain ditutup. Pratinjau menjalankan langkah yang sama tanpa menulis.
     *
     * @param  list<array{line: int, values: array<string, string>, raw: array<string, string>, error: ?string}>  $rows
     * @return array{rows: list<array<string, mixed>>, failed: bool, opened: list<string>, closed: list<string>, updated: list<string>, unchanged: int, open: list<array<string, mixed>>}
     */
    public function run(array $rows, string $actor, bool $dryRun): array
    {
        DB::beginTransaction();

        try {
            $report = $this->apply($rows, $actor);
            $dryRun || $report['failed'] ? DB::rollBack() : DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }

        return $report;
    }

    /**
     * Aksi massal di menu Katalog.
     *
     * @param  array<int, int>  $ids
     * @return int jumlah jenis yang berubah
     */
    public function set(array $ids, bool $open, User $actor): int
    {
        Gate::forUser($actor)->authorize('update', CatalogItem::class);

        return DB::transaction(function () use ($ids, $open, $actor): int {
            $changed = CatalogItem::query()->whereKey($ids)->where('is_borrowable', ! $open)->orderBy('id')->lockForUpdate()->pluck('id')->all();

            if ($changed !== []) {
                CatalogItem::query()->whereKey($changed)->update(['is_borrowable' => $open]);
                $this->audit->record($open ? 'catalog.student_opened' : 'catalog.student_closed', 'catalog_items', $actor, null, ['ids' => $changed]);
            }

            return count($changed);
        });
    }

    /**
     * @param  list<array{line: int, values: array<string, string>, raw: array<string, string>, error: ?string}>  $rows
     * @return array<string, mixed>
     */
    private function apply(array $rows, string $actor): array
    {
        // Satu kunci dengan impor aset, supaya jenis baru tidak muncul di tengah pencocokan.
        $this->import->lock();
        CatalogItem::query()->orderBy('id')->lockForUpdate()->pluck('id');

        $items = $this->items();
        $wanted = [];
        $plan = array_map(function (array $row) use ($items, &$wanted): array {
            $values = $row['values'];
            $entry = ['line' => $row['line'], 'name' => $this->label($values), 'reason' => $row['error'] ?? $this->invalid($values), 'opened' => 0, 'empty' => 0];

            if ($entry['reason'] !== null) {
                return $entry;
            }

            $matches = $items->filter(fn (CatalogItem $item): bool => $item->is_active && $this->matches($item, $values));

            if ($matches->isEmpty()) {
                return [...$entry, 'reason' => 'tidak cocok dengan jenis aktif mana pun'];
            }

            $clash = $matches->first(fn (CatalogItem $item): bool => isset($wanted[$item->id]) && Kunci::dari($wanted[$item->id]['kelompok']) !== Kunci::dari($values['kelompok']));

            if ($clash !== null) {
                return [...$entry, 'reason' => "{$clash->fullName()} sudah masuk kelompok {$wanted[$clash->id]['kelompok']} di baris {$wanted[$clash->id]['line']}"];
            }

            // Jenis pinjaman tanpa unit aktif tetap ditutup, karena katalog siswa menampilkan jenis yang belum punya unit.
            $open = $matches->filter(fn (CatalogItem $item): bool => $item->is_consumable || $item->active_count > 0);

            foreach ($open as $item) {
                // Baris lain bisa mencakup jenis yang sama. Batas yang terisi menang, dan yang terkecil dipakai.
                $limits = array_filter([$wanted[$item->id]['maks'] ?? null, (int) $values['maks_unit'] ?: null]);
                $wanted[$item->id] = ['line' => $row['line'], 'kelompok' => $values['kelompok'], 'maks' => $limits === [] ? null : min($limits)];
            }

            return [...$entry, 'opened' => $open->count(), 'empty' => $matches->count() - $open->count()];
        }, $rows);

        $opened = $items->filter(fn (CatalogItem $item): bool => isset($wanted[$item->id]) && ! $item->is_borrowable);
        $closed = $items->filter(fn (CatalogItem $item): bool => ! isset($wanted[$item->id]) && $item->is_borrowable);
        $updated = $items->map(fn (CatalogItem $item): array => ['item' => $item, 'changes' => isset($wanted[$item->id]) ? $this->settings($item, $wanted[$item->id]) : []])
            ->filter(fn (array $row): bool => $row['changes'] !== []);
        $report = [
            'rows' => $plan,
            'failed' => array_filter(array_column($plan, 'reason'), fn (?string $reason): bool => $reason !== null) !== [],
            'opened' => $opened->map($this->describe(...))->values()->all(),
            'closed' => $closed->map($this->describe(...))->values()->all(),
            'updated' => $updated->map(fn (array $row): string => $this->describe($row['item']).$this->describeSettings($row['changes']))->values()->all(),
            'unchanged' => $items->count() - $opened->count() - $closed->count(),
            'open' => $items->filter(fn (CatalogItem $item): bool => isset($wanted[$item->id]))->map($this->availability(...))->values()->all(),
        ];

        if ($report['failed'] || ($opened->isEmpty() && $closed->isEmpty() && $updated->isEmpty())) {
            return $report;
        }

        CatalogItem::query()->whereKey($opened->modelKeys())->update(['is_borrowable' => true]);
        CatalogItem::query()->whereKey($closed->modelKeys())->update(['is_borrowable' => false]);
        $updated->each(fn (array $row) => CatalogItem::query()->whereKey($row['item']->id)->update($row['changes']));
        $this->audit->record('catalog.student_access', 'catalog_items', null, null, [
            'actor' => $actor, 'opened' => $opened->count(), 'closed' => $closed->count(), 'updated' => $updated->count(), 'unchanged' => $report['unchanged'],
        ]);

        return $report;
    }

    /**
     * Kelompok hanya untuk barang pinjaman. maks_unit kosong berarti batas yang sudah diatur petugas tidak diubah.
     *
     * @param  array{line: int, kelompok: string, maks: ?int}  $wanted
     * @return array<string, int|string> kolom yang berbeda
     */
    private function settings(CatalogItem $item, array $wanted): array
    {
        $changes = [];

        if (! $item->is_consumable && $item->kelompok_siswa !== $wanted['kelompok']) {
            $changes['kelompok_siswa'] = $wanted['kelompok'];
        }

        if ($wanted['maks'] !== null && $item->max_per_request !== $wanted['maks']) {
            $changes['max_per_request'] = $wanted['maks'];
        }

        return $changes;
    }

    /** @param  array<string, int|string>  $changes */
    private function describeSettings(array $changes): string
    {
        return (isset($changes['kelompok_siswa']) ? " | kelompok {$changes['kelompok_siswa']}" : '')
            .(isset($changes['max_per_request']) ? " | maksimal {$changes['max_per_request']}" : '');
    }

    /** @return Collection<int, CatalogItem> */
    private function items(): Collection
    {
        return CatalogItem::query()->with(['type', 'manufacturer'])->withStock()->withAvailableCount()->withCount([
            'assets as active_count' => fn (Builder $assets) => $assets->where('assets.is_active', true),
            'assets as ready_count' => fn (Builder $assets) => $assets->where('assets.is_active', true)->where('operational_status', OperationalStatus::Ready),
            'assets as ready_verify_count' => fn (Builder $assets) => $assets->where('assets.is_active', true)
                ->where('operational_status', OperationalStatus::Ready)->where('needs_verification', true),
            'assets as verify_count' => fn (Builder $assets) => $assets->where('assets.is_active', true)->where('needs_verification', true),
            'assets as fixed_count' => fn (Builder $assets) => $assets->where('assets.is_active', true)->where('operational_status', OperationalStatus::PermanentPlacement),
            'assets as damaged_count' => fn (Builder $assets) => $assets->where('assets.is_active', true)->where('condition_status', ConditionStatus::Damaged),
            'assets as allocated_count' => fn (Builder $assets) => $assets->where('assets.is_active', true)->whereHas('activeAllocations'),
        ])->orderBy('name')->orderBy('id')->get();
    }

    /** @param  array<string, string>  $values */
    private function matches(CatalogItem $item, array $values): bool
    {
        $request = Kunci::dari($values['izin']) === self::REQUEST;

        if ($item->is_consumable !== $request || Kunci::dari($request ? $item->name : $item->type?->name) !== Kunci::dari($values['barang'])) {
            return false;
        }

        foreach (['pabrikan' => $item->manufacturer?->name, 'model' => $item->model, 'spesifikasi' => $item->specification] as $column => $value) {
            if ($values[$column] !== '' && Kunci::dari($value) !== Kunci::dari($values[$column])) {
                return false;
            }
        }

        return true;
    }

    /** @param  array<string, string>  $values */
    private function invalid(array $values): ?string
    {
        foreach (['kelompok', 'barang', 'izin'] as $column) {
            if ($values[$column] === '') {
                return "{$column} kosong";
            }
        }

        return match (true) {
            mb_strlen($values['kelompok']) > 100 => 'kelompok lebih dari 100 karakter',
            ! in_array(Kunci::dari($values['izin']), [self::LOAN, self::REQUEST], true) => 'izin harus pinjam atau minta',
            $values['maks_unit'] !== '' && preg_match('/\A[1-9][0-9]{0,4}\z/', $values['maks_unit']) !== 1 => 'maks_unit harus bilangan bulat mulai dari 1, atau kosong',
            (int) $values['maks_unit'] > CatalogItem::MAX_PER_REQUEST => 'maks_unit paling besar '.CatalogItem::MAX_PER_REQUEST,
            ! $this->validParts($values['kelengkapan']) => 'kelengkapan harus seperti "1 Adaptor; 1 Kabel USB", "-", atau kosong',
            default => null,
        };
    }

    private function validParts(string $parts): bool
    {
        if ($parts === '' || $parts === '-') {
            return true;
        }

        foreach (explode(';', $parts) as $part) {
            if (preg_match('/\A[1-9][0-9]{0,2} \S.{0,99}\z/u', trim($part)) !== 1) {
                return false;
            }
        }

        return true;
    }

    /** @param  array<string, string>  $values */
    private function label(array $values): string
    {
        return implode(' | ', array_filter([$values['barang'], $values['pabrikan'], $values['model'], $values['spesifikasi']], fn (string $value): bool => $value !== ''));
    }

    private function describe(CatalogItem $item): string
    {
        return "{$item->fullName()} (id {$item->id})";
    }

    /** @return array{name: string, loan: bool, available: int, text: string, ready: int, ready_verify: int, causes: list<string>} */
    private function availability(CatalogItem $item): array
    {
        $loan = ! $item->is_consumable;
        $available = $loan ? (int) $item->available_count : $item->availableStock();
        $causes = $loan
            ? array_filter([
                'perlu verifikasi' => $item->verify_count,
                'terpasang tetap' => $item->fixed_count,
                'rusak' => $item->damaged_count,
                'sedang dalam transaksi' => $item->allocated_count,
            ])
            : [];

        // Satu unit bisa punya lebih dari satu sebab.
        return [
            'name' => $this->describe($item),
            'loan' => $loan,
            'available' => $available,
            'text' => $loan
                ? "{$available} dari {$item->active_count} unit bisa dipinjam"
                : 'tersedia '.($item->stockBalance?->label($available) ?? '0, belum punya stok'),
            'ready' => (int) $item->ready_count,
            'ready_verify' => (int) $item->ready_verify_count,
            'causes' => $loan
                ? ($causes === [] ? ['statusnya bukan Tersedia'] : array_map(fn (string $cause, int $total): string => "{$total} {$cause}", array_keys($causes), $causes))
                : ['stok habis'],
        ];
    }
}
