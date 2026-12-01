<?php

namespace App\Services;

use App\Enums\BorrowingItemStatus;
use App\Exceptions\WorkflowException;
use App\Models\Asset;
use App\Models\Category;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Mode --perbarui: memindahkan aset hasil impor ke struktur Kategori > Tipe > Pabrikan > Model.
 *
 * Yang diubah hanya jenis katalog dan needs_verification (hanya dari tidak menjadi ya). Aset yang pernah disentuh orang tidak diubah. Atomik.
 */
class AssetReclassification
{
    public function __construct(private AssetImport $import, private AuditLogger $audit) {}

    /**
     * @param  list<array{line: int, values: array<string, string>, raw: array<string, string>, error: ?string}>  $rows
     * @return array{rows: list<array<string, mixed>>, categories: list<string>, types: list<string>, manufacturers: list<string>, warnings: list<string>, kinds: AssetKinds, inherit: array<string, array<string, mixed>>}
     */
    private function plan(array $rows): array
    {
        $masters = $this->import->masters();
        $kinds = new AssetKinds($masters['categories']);
        $fileUnits = array_count_values(array_map($this->import->unitKey(...), $rows));
        $assets = $this->assets($rows);
        $facts = $this->facts($assets);
        $inherit = [];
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

            $entry = ['line' => $row['line'], 'number' => $asset?->inventory_number, 'name' => $kind['name'] ?? $values['tipe'], 'reason' => $reason, 'kept' => false];

            if ($reason !== null) {
                $plan[] = [...$entry, 'status' => 'error'];

                continue;
            }

            $wanted = $this->import->needsVerification($values, $kind);
            // Hanya boleh naik. Yang sudah perlu verifikasi hanya bisa dilepas petugas lewat Verifikasi.
            $verify = $wanted || $asset?->needs_verification === true;
            $entry['kept'] = $verify && ! $wanted;

            if ($asset !== null && $asset->catalog_item_id === $kind['id'] && $asset->needs_verification === $verify) {
                $plan[] = [...$entry, 'status' => 'same'];

                continue;
            }

            $skip = $this->skipReason($asset, $kind, $facts);

            if ($skip !== null) {
                $plan[] = [...$entry, 'status' => 'skip', 'reason' => $skip, 'kept' => false];

                continue;
            }

            $kinds->claim($kind['key']);
            $old = $asset->catalogItem;

            if ($old->id !== $kind['id']) {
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
            'warnings' => $kinds->warnings(),
            'kinds' => $kinds,
            'inherit' => $inherit,
        ];
    }

    /**
     * Satu jalur untuk pratinjau dan sungguhan: semuanya ditulis di dalam transaksi, dihitung dari yang benar-benar tertulis,
     * lalu dibatalkan bila dry-run. Opsi --buat-* yang kurang hanya menolak eksekusi sungguhan.
     *
     * @param  list<array{line: int, values: array<string, string>, raw: array<string, string>, error: ?string}>  $rows
     * @return array<string, mixed> isi plan() ditambah hasil penulisan, refused berisi alasan bila ditolak
     */
    public function run(array $rows, bool $createMasters, bool $createTypes, string $actor, bool $dryRun): array
    {
        DB::beginTransaction();

        try {
            $report = $this->apply($rows, $createMasters, $createTypes, $actor, $dryRun);
            $dryRun || $report['refused'] !== null ? DB::rollBack() : DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }

        return $report;
    }

    /**
     * @param  list<array{line: int, values: array<string, string>, raw: array<string, string>, error: ?string}>  $rows
     * @return array<string, mixed>
     */
    private function apply(array $rows, bool $createMasters, bool $createTypes, string $actor, bool $dryRun): array
    {
        $this->import->lock();

        // Aset dikunci, supaya verifikasi yang bersamaan tidak tertimpa.
        $plan = $this->plan($rows);
        $entries = collect($plan['rows']);
        $report = [
            ...$plan,
            'refused' => $entries->contains('status', 'error') ? 'Ada galat. Tidak ada yang ditulis.' : null,
            'missing' => null,
            'updated' => 0,
            'skipped' => $entries->where('status', 'skip')->count(),
            'catalog_created' => 0,
            'emptied' => [],
        ];

        if ($report['refused'] !== null) {
            return $report;
        }

        try {
            $this->import->requireOptions([...$plan['categories'], ...$plan['manufacturers']], $plan['types'], $createMasters, $createTypes);
        } catch (WorkflowException $exception) {
            $report['missing'] = $exception->getMessage();

            if (! $dryRun) {
                return [...$report, 'refused' => $report['missing']];
            }
        }

        $categories = [];
        $left = [];

        foreach ($entries->where('status', 'update') as $row) {
            $asset = $row['asset'];
            $old = $asset->catalogItem;
            $category = $categories[$row['category']] ??= Category::query()->firstOrCreate(['name' => $row['category']])->id;

            $asset->forceFill([
                'catalog_item_id' => $plan['kinds']->ensure($row['kind']['key'], $category, $plan['inherit'][$row['kind']['key']] ?? []),
                'needs_verification' => $row['verify'],
            ])->save();
            $report['updated']++;

            if ($asset->wasChanged('catalog_item_id')) {
                $left[$old->id] = "{$old->name} (id {$old->id})";
            }
        }

        $report['catalog_created'] = $plan['kinds']->createdItems();
        $used = DB::table('assets')->whereIn('catalog_item_id', array_keys($left))->pluck('catalog_item_id', 'catalog_item_id')->all();
        $report['emptied'] = array_values(array_diff_key($left, $used));

        if ($report['updated'] > 0) {
            $this->audit->record('asset.import_updated', 'assets', null, null, [
                'actor' => $actor, 'updated' => $report['updated'], 'skipped' => $report['skipped'], 'catalog_created' => $report['catalog_created'],
            ]);
        }

        return $report;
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
    private function assets(array $rows): Collection
    {
        $references = array_values(array_unique(array_map(fn (array $row): string => $row['raw']['source_reference'], $rows)));

        return Asset::query()->whereIn('source_reference', $references)->whereNotNull('source_unit')
            ->with('catalogItem')->orderBy('id')->lockForUpdate()->get()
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
}
