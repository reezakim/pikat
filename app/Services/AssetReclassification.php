<?php

namespace App\Services;

use App\Enums\BorrowingItemStatus;
use App\Exceptions\WorkflowException;
use App\Models\Asset;
use App\Models\Category;
use App\Support\CsvBerkas;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Mode --perbarui: memindahkan aset hasil impor ke struktur Kategori > Tipe > Pabrikan > Model.
 *
 * Yang diubah hanya jenis katalog dan needs_verification. Aset yang pernah disentuh orang tidak diubah. Atomik.
 */
class AssetReclassification
{
    public function __construct(private AssetImport $import, private AuditLogger $audit) {}

    /**
     * @param  list<array{line: int, values: array<string, string>, raw: array<string, string>, error: ?string}>  $rows
     * @return array{rows: list<array<string, mixed>>, categories: list<string>, types: list<string>, manufacturers: list<string>, items: int, emptied: list<string>, warnings: list<string>, kinds: AssetKinds, inherit: array<string, array<string, mixed>>}
     */
    public function plan(array $rows, bool $lock = false): array
    {
        $masters = $this->import->masters();
        $kinds = new AssetKinds($masters['categories']);
        $fileUnits = array_count_values(array_map($this->import->unitKey(...), $rows));
        $assets = $this->assets($rows, $lock);
        $facts = $this->facts($assets);
        $inherit = [];
        $moves = [];
        $plan = [];

        foreach ($rows as $row) {
            $values = $row['values'];
            $asset = $assets->get($this->import->unitKey($row));
            $kind = null;
            $reason = $row['error']
                ?? $this->import->rowError($row, $fileUnits)
                ?? $this->import->masterError($masters['categories'], $values['category'], 'kategori');

            if ($reason === null) {
                $kind = $kinds->match($values);
                $reason = $kind['error'];
            }

            $entry = ['line' => $row['line'], 'number' => $asset?->inventory_number, 'name' => $kind['name'] ?? $values['tipe'], 'reason' => $reason];

            if ($reason !== null) {
                $plan[] = [...$entry, 'status' => 'error'];

                continue;
            }

            $verify = $this->import->needsVerification($values, $kind);

            if ($asset !== null && $asset->catalog_item_id === $kind['id'] && $asset->needs_verification === $verify) {
                $plan[] = [...$entry, 'status' => 'same'];

                continue;
            }

            $skip = $this->skipReason($asset, $kind, $facts);

            if ($skip !== null) {
                $plan[] = [...$entry, 'status' => 'skip', 'reason' => $skip];

                continue;
            }

            $kinds->claim($kind['key']);
            $old = $asset->catalogItem;

            if ($old->id !== $kind['id']) {
                $moves[$old->id]['out'] = ($moves[$old->id]['out'] ?? 0) + 1;
                $moves[$old->id]['name'] = $old->name;

                if ($kind['id'] !== null) {
                    $moves[$kind['id']]['in'] = ($moves[$kind['id']]['in'] ?? 0) + 1;
                }

                // Barang yang tidak boleh dipinjam tidak menjadi boleh hanya karena jenisnya dirapikan.
                $inherited = $inherit[$kind['key']] ?? ['is_borrowable' => true, 'borrow_cutoff_time' => null];
                $inherit[$kind['key']] = [
                    'is_borrowable' => $inherited['is_borrowable'] && $old->is_borrowable && $old->is_active,
                    'borrow_cutoff_time' => min(array_filter([$inherited['borrow_cutoff_time'], $old->borrow_cutoff_time]) ?: [null]),
                ];
            }

            $plan[] = [...$entry, 'status' => 'update', 'asset' => $asset, 'kind' => $kind, 'category' => $values['category'], 'verify' => $verify];
        }

        return [
            'rows' => $plan,
            'categories' => $kinds->newCategories(),
            'types' => $kinds->newTypes(),
            'manufacturers' => $kinds->newManufacturers(),
            'items' => count($kinds->newItems()),
            'emptied' => $this->emptied($moves),
            'warnings' => $kinds->warnings(),
            'kinds' => $kinds,
            'inherit' => $inherit,
        ];
    }

    /**
     * @param  list<array{line: int, values: array<string, string>, raw: array<string, string>, error: ?string}>  $rows
     * @return array{updated: int, skipped: int, catalog_created: int}
     */
    public function commit(array $rows, bool $createMasters, bool $createTypes, string $actor): array
    {
        return DB::transaction(function () use ($rows, $createMasters, $createTypes, $actor): array {
            $this->import->lock();

            // Direncanakan ulang dengan aset terkunci, supaya verifikasi yang bersamaan tidak tertimpa.
            $plan = $this->plan($rows, lock: true);
            $entries = collect($plan['rows']);

            if ($entries->contains('status', 'error')) {
                throw new WorkflowException('Masih ada galat, tidak ada yang ditulis.');
            }

            $this->import->requireOptions([...$plan['categories'], ...$plan['manufacturers']], $plan['types'], $createMasters, $createTypes);

            $updates = $entries->where('status', 'update');
            $result = [
                'updated' => $updates->count(),
                'skipped' => $entries->where('status', 'skip')->count(),
                'catalog_created' => $plan['items'],
            ];
            $categories = [];

            foreach ($updates as $row) {
                $category = $categories[$row['category']] ??= Category::query()->firstOrCreate(['name' => $row['category']])->id;

                $row['asset']->forceFill([
                    'catalog_item_id' => $plan['kinds']->ensure($row['kind']['key'], $category, $plan['inherit'][$row['kind']['key']] ?? []),
                    'needs_verification' => $row['verify'],
                ])->save();
            }

            if ($result['updated'] > 0) {
                $this->audit->record('asset.import_updated', 'assets', null, null, ['actor' => $actor, ...$result]);
            }

            return $result;
        });
    }

    /**
     * @param  array<string, mixed>  $kind
     * @param  array<string, array<int, int>>  $facts
     */
    private function skipReason(?Asset $asset, array $kind, array $facts): ?string
    {
        return match (true) {
            $asset === null => 'belum pernah diimpor',
            isset($facts['manual'][$asset->id]) => 'pernah diubah atau diverifikasi petugas',
            isset($facts['borrowed'][$asset->id]) => 'punya riwayat peminjaman',
            isset($facts['requested'][$asset->catalog_item_id]) => 'jenis lamanya sedang diajukan siswa',
            ! $asset->is_active => 'sudah diarsipkan',
            ! in_array($asset->operational_status, AssetImport::STATUSES, true) => 'status operasionalnya bukan dari impor',
            $kind['id'] !== null && $kind['id'] !== $asset->catalog_item_id && $kind['borrowable']
                && ! ($asset->catalogItem->is_borrowable && $asset->catalogItem->is_active) => 'jenis lamanya tidak dipinjamkan, jenis tujuannya dipinjamkan',
            default => null,
        };
    }

    /**
     * @param  list<array{values: array<string, string>, raw: array<string, string>}>  $rows
     * @return Collection<string, Asset>
     */
    private function assets(array $rows, bool $lock): Collection
    {
        $references = array_values(array_unique(array_map(fn (array $row): string => $row['raw']['source_reference'], $rows)));

        return Asset::query()->whereIn('source_reference', $references)->whereNotNull('source_unit')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->with('catalogItem')->orderBy('id')->get()
            ->keyBy(fn (Asset $asset): string => $this->import->key($asset->source_reference, (string) $asset->source_unit));
    }

    /**
     * @param  Collection<string, Asset>  $assets
     * @return array<string, array<int, int>>
     */
    private function facts(Collection $assets): array
    {
        $ids = $assets->pluck('id');

        return [
            // Impor dan mode ini mencatat audit tanpa subject_id, jadi setiap catatan per aset berasal dari orang.
            'manual' => DB::table('audit_logs')->where('subject_type', 'assets')->whereIn('subject_id', $ids)->pluck('subject_id', 'subject_id')->all(),
            'borrowed' => DB::table('borrowing_items')->whereIn('asset_id', $ids)->pluck('asset_id', 'asset_id')->all(),
            // Pengajuan yang belum diputuskan akan kehilangan unitnya bila dipindah.
            'requested' => DB::table('borrowing_items')->whereIn('catalog_item_id', $assets->pluck('catalog_item_id')->unique())
                ->where('item_status', BorrowingItemStatus::Requested->value)->pluck('catalog_item_id', 'catalog_item_id')->all(),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $moves
     * @return list<string>
     */
    private function emptied(array $moves): array
    {
        $counts = DB::table('assets')->whereIn('catalog_item_id', array_keys($moves))->groupBy('catalog_item_id')
            ->selectRaw('catalog_item_id, count(*) AS jumlah')->pluck('jumlah', 'catalog_item_id');
        $emptied = [];

        foreach ($moves as $id => $move) {
            if (isset($move['out']) && $counts[$id] - $move['out'] + ($move['in'] ?? 0) === 0) {
                $emptied[] = CsvBerkas::rapikan($move['name'])." (id {$id})";
            }
        }

        return $emptied;
    }
}
