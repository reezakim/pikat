<?php

namespace App\Services;

use App\Enums\BorrowingItemStatus;
use App\Enums\ConditionStatus;
use App\Enums\OperationalStatus;
use App\Exceptions\WorkflowException;
use App\Models\Asset;
use App\Models\Category;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Mode --perbarui: memindahkan aset hasil impor ke struktur Kategori > Tipe > Pabrikan > Model.
 *
 * Yang diubah hanya jenis katalog dan needs_verification (hanya dari tidak menjadi ya). Dengan --status, juga perpindahan antara
 * Tersedia dan Terpasang tetap. Aset yang pernah disentuh orang tidak diubah. Atomik.
 */
class AssetReclassification
{
    /** Hanya dua status ini yang boleh dipindahkan --status, bolak-balik. */
    private const MOVABLE = [OperationalStatus::Ready, OperationalStatus::PermanentPlacement];

    public function __construct(private AssetImport $import, private AuditLogger $audit) {}

    /**
     * @param  list<array{line: int, values: array<string, string>, raw: array<string, string>, error: ?string}>  $rows
     * @return array{rows: list<array<string, mixed>>, categories: list<string>, types: list<string>, manufacturers: list<string>, warnings: list<string>, kinds: AssetKinds, inherit: array<string, array<string, mixed>>}
     */
    private function plan(array $rows, bool $withStatus): array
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

            $entry = ['line' => $row['line'], 'number' => $asset?->inventory_number, 'name' => $kind['name'] ?? $values['tipe'], 'reason' => $reason, 'kept' => false, 'move' => null, 'status_reason' => null];

            if ($reason !== null) {
                $plan[] = [...$entry, 'status' => 'error'];

                continue;
            }

            $wanted = $this->import->needsVerification($values, $kind);
            // Hanya boleh naik. Yang sudah perlu verifikasi hanya bisa dilepas petugas lewat Verifikasi.
            $verify = $wanted || $asset?->needs_verification === true;
            $entry['kept'] = $verify && ! $wanted;

            $sameKind = $asset !== null && $asset->catalog_item_id === $kind['id'] && $asset->needs_verification === $verify;
            $target = OperationalStatus::from($values['operational_status']);

            if ($withStatus && $asset !== null && $asset->operational_status !== $target) {
                $entry['status_reason'] = $this->statusReason($asset, $target, $facts);
                $entry['move'] = $entry['status_reason'] === null ? $target : null;
            }

            if ($sameKind && $entry['move'] === null && $entry['status_reason'] === null) {
                $plan[] = [...$entry, 'status' => 'same'];

                continue;
            }

            // Jenisnya sudah sesuai: hanya statusnya yang dinilai. Selain itu, unit yang jenisnya dilewati dilewati seluruhnya.
            $skip = $sameKind
                ? ($entry['status_reason'] === null ? null : "status tidak diubah, {$entry['status_reason']}")
                : $this->skipReason($asset, $kind, $facts);

            if ($skip !== null) {
                $plan[] = [...$entry, 'status' => 'skip', 'reason' => $skip, 'kept' => false, 'move' => null, 'status_reason' => null];

                continue;
            }

            $kinds->claim($kind['key']);
            $old = $asset->catalogItem;

            if ($old->id !== $kind['id']) {
                // Barang yang tidak boleh dipinjam tidak menjadi boleh hanya karena jenisnya dirapikan.
                $inherited = $inherit[$kind['key']] ?? ['is_borrowable' => true, 'borrow_cutoff_time' => null, 'kelompok_siswa' => null, 'max_per_request' => null, 'kelengkapan' => $old->kelengkapan];
                $inherit[$kind['key']] = [
                    'is_borrowable' => $inherited['is_borrowable'] && $old->is_borrowable && $old->is_active,
                    'borrow_cutoff_time' => min(array_filter([$inherited['borrow_cutoff_time'], $old->borrow_cutoff_time]) ?: [null]),
                    'kelompok_siswa' => $inherited['kelompok_siswa'] ?? $old->kelompok_siswa,
                    'max_per_request' => min(array_filter([$inherited['max_per_request'], $old->max_per_request]) ?: [null]),
                    // Kelengkapan yang berbeda tidak ditebak, jadi menjadi belum diisi.
                    'kelengkapan' => $inherited['kelengkapan'] === $old->kelengkapan ? $old->kelengkapan : null,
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
     * @param  bool  $withStatus  pindahkan juga Tersedia dan Terpasang tetap mengikuti operational_status
     * @return array<string, mixed> isi plan() ditambah hasil penulisan, refused berisi alasan bila ditolak
     */
    public function run(array $rows, bool $createMasters, bool $createTypes, string $actor, bool $dryRun, bool $withStatus = false): array
    {
        DB::beginTransaction();

        try {
            $report = $this->apply($rows, $createMasters, $createTypes, $actor, $dryRun, $withStatus);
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
    private function apply(array $rows, bool $createMasters, bool $createTypes, string $actor, bool $dryRun, bool $withStatus): array
    {
        $this->import->lock();

        // Aset dikunci, supaya verifikasi yang bersamaan tidak tertimpa.
        $plan = $this->plan($rows, $withStatus);
        $entries = collect($plan['rows']);
        $report = [
            ...$plan,
            'refused' => $entries->contains('status', 'error') ? 'Ada galat. Tidak ada yang ditulis.' : null,
            'missing' => null,
            'updated' => 0,
            'skipped' => $entries->where('status', 'skip')->count(),
            'catalog_created' => 0,
            'emptied' => [],
            // [status tujuan => [tipe => jumlah unit]]
            'moved' => [],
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
                ...($row['move'] === null ? [] : ['operational_status' => $row['move']]),
            ])->save();
            $report['updated']++;

            if ($row['move'] !== null) {
                $moved = &$report['moved'][$row['move']->value][$row['kind']['type']];
                $moved = ($moved ?? 0) + 1;
                unset($moved);
            }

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
                ...($withStatus ? ['status_changed' => array_map(array_sum(...), $report['moved'])] : []),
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
     * Alasan status unit tidak mengikuti berkas, atau null bila boleh dipindah.
     *
     * @param  array<string, array<int, int>>  $facts
     */
    private function statusReason(Asset $asset, OperationalStatus $target, array $facts): ?string
    {
        return match (true) {
            isset($facts['allocated'][$asset->id]) => 'unitnya sedang dialokasikan ke transaksi',
            isset($facts['manual'][$asset->id]) => 'pernah diubah atau diverifikasi petugas',
            ! $asset->is_active => 'sudah diarsipkan',
            $asset->condition_status === ConditionStatus::Damaged => 'kondisinya rusak',
            ! in_array($asset->operational_status, self::MOVABLE, true) => "statusnya sekarang {$asset->operational_status->getLabel()}",
            ! in_array($target, self::MOVABLE, true) => "status di berkas {$target->getLabel()}",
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
            'allocated' => DB::table('borrowing_items')->whereIn('asset_id', $ids)
                ->whereIn('item_status', array_column(BorrowingItemStatus::activeAllocations(), 'value'))->pluck('asset_id', 'asset_id')->all(),
            'borrowed' => DB::table('borrowing_items')->whereIn('asset_id', $ids)->pluck('asset_id', 'asset_id')->all(),
            // Pengajuan yang belum diputuskan akan kehilangan unitnya bila dipindah.
            'requested' => DB::table('borrowing_items')->whereIn('catalog_item_id', $assets->pluck('catalog_item_id')->unique())
                ->where('item_status', BorrowingItemStatus::Requested->value)->pluck('catalog_item_id', 'catalog_item_id')->all(),
        ];
    }
}
