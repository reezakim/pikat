<?php

namespace App\Services;

use App\Enums\BorrowingItemStatus;
use App\Enums\BulkTarget;
use App\Enums\OperationalStatus;
use App\Enums\StockMovementType;
use App\Exceptions\WorkflowException;
use App\Models\BorrowingItem;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Hapus massal, khusus Admin. Yang masih dipakai atau punya riwayat ditahan, sisanya dihapus dalam satu transaksi.
 *
 * Tabel dan kolom hanya dari kelas ini, tidak pernah dari masukan.
 */
class BulkDeletion
{
    public const AUDIT_ACTION = 'bulk.deleted';

    public function __construct(private AuditLogger $audit) {}

    /**
     * Hanya membaca.
     *
     * @param  array<int, int>  $ids
     * @return array{deletable: array<int, string>, held: array<int, array{name: string, reason: string}>}
     */
    public function preview(BulkTarget $target, array $ids, User $actor): array
    {
        Gate::forUser($actor)->authorize('bulkDelete', $target->model());

        return $this->inspect($target, $ids);
    }

    /**
     * @param  array<int, int>  $ids
     * @param  int  $confirmed  jumlah yang diketik. Harus sama dengan yang bisa dihapus saat ini.
     * @return array{deleted: int, held: array<int, array{name: string, reason: string}>, files_failed: int}
     */
    public function run(BulkTarget $target, array $ids, int $confirmed, User $actor): array
    {
        Gate::forUser($actor)->authorize('bulkDelete', $target->model());

        try {
            [$plan, $files] = DB::transaction(function () use ($target, $ids, $confirmed, $actor): array {
                $this->lock($target, $ids);

                // Dinilai ulang di bawah kunci: keadaan bisa berubah sejak pratinjau dibuka.
                $plan = $this->inspect($target, $ids);
                $count = count($plan['deletable']);

                if ($count === 0) {
                    throw new WorkflowException('Tidak ada yang bisa dihapus.');
                }

                if ($count !== $confirmed) {
                    throw new WorkflowException("Yang bisa dihapus sekarang {$count}, bukan {$confirmed}. Tidak ada yang dihapus. Periksa lagi pratinjaunya.");
                }

                $deleted = array_keys($plan['deletable']);
                [$files, $extra] = $this->delete($target, $deleted);

                $this->audit->record(self::AUDIT_ACTION, $target->value, $actor,
                    ['ids' => $deleted, 'names' => array_values($plan['deletable']), ...$extra],
                    ['deleted' => $count, 'held' => count($plan['held'])]);

                return [$plan, $files];
            });
        } catch (QueryException $exception) {
            // Jaring pengaman: rujukan yang baru dibuat atau belum terdaftar di sini ditahan foreign key.
            if (in_array((string) $exception->getCode(), ['23001', '23503'], true)) {
                throw new WorkflowException('Ada data yang baru saja dipakai. Tidak ada yang dihapus. Periksa lagi pratinjaunya.');
            }

            throw $exception;
        }

        return ['deleted' => count($plan['deletable']), 'held' => $plan['held'], 'files_failed' => $this->discard($files)];
    }

    /**
     * @param  array<int, int>  $ids
     * @return array{deletable: array<int, string>, held: array<int, array{name: string, reason: string}>}
     */
    private function inspect(BulkTarget $target, array $ids): array
    {
        $names = $this->names($target, $ids);
        $reasons = [];

        foreach ($this->checks($target, array_keys($names)) as $reason => $found) {
            foreach ($found as $id) {
                $reasons[$id][$reason] = $reason;
            }
        }

        $plan = ['deletable' => [], 'held' => []];

        foreach ($names as $id => $name) {
            if (isset($reasons[$id])) {
                $plan['held'][$id] = ['name' => $name, 'reason' => implode(', ', $reasons[$id])];
            } else {
                $plan['deletable'][$id] = $name;
            }
        }

        return $plan;
    }

    /**
     * Alasan menahan. Data dengan riwayat tidak pernah dihapus massal (BR-072).
     *
     * @param  array<int, int>  $ids
     * @return array<string, array<int, int>> [alasan => id yang ditahan]
     */
    private function checks(BulkTarget $target, array $ids): array
    {
        return match ($target) {
            BulkTarget::Manufacturer => [
                'masih dipakai katalog' => $this->references('catalog_items', 'manufacturer_id', $ids),
            ],
            BulkTarget::Location => [
                'masih dipakai aset' => $this->references('assets', 'location_id', $ids),
                'masih dipakai saldo stok' => $this->references('stock_balances', 'location_id', $ids),
                'punya sub-lokasi' => $this->references('locations', 'parent_id', $ids),
            ],
            BulkTarget::Category => [
                'masih punya tipe' => $this->references('asset_types', 'category_id', $ids),
                'masih punya jenis katalog' => $this->references('catalog_items', 'category_id', $ids),
                'punya sub-kategori' => $this->references('categories', 'parent_id', $ids),
            ],
            BulkTarget::AssetType => [
                'masih dipakai katalog' => $this->references('catalog_items', 'type_id', $ids),
            ],
            BulkTarget::CatalogItem => $this->catalogChecks($ids),
            BulkTarget::Asset => [
                'sedang dipinjam' => [
                    ...$this->references('borrowing_items', 'asset_id', $ids, fn ($query) => $query->whereIn('item_status', BorrowingItemStatus::activeAllocations())),
                    ...$this->references('assets', 'id', $ids, fn ($query) => $query->whereIn('operational_status', [OperationalStatus::Borrowed, OperationalStatus::PendingInspection])),
                ],
                'pernah dipinjam atau diminta' => $this->references('borrowing_items', 'asset_id', $ids),
                'punya laporan kerusakan' => $this->references('follow_ups', 'asset_id', $ids),
                // Pembuatan lewat layar bukan perubahan. Impor dicatat tanpa subject_id.
                'pernah diverifikasi atau diubah petugas' => $this->references('audit_logs', 'subject_id', $ids,
                    fn ($query) => $query->where('subject_type', 'assets')->where('action', '<>', 'asset.created')),
            ],
            BulkTarget::Stock => $this->stockChecks($ids),
        };
    }

    /**
     * @param  array<int, int>  $ids
     * @return array<string, array<int, int>>
     */
    private function catalogChecks(array $ids): array
    {
        return [
            'masih punya aset' => $this->references('assets', 'catalog_item_id', $ids),
            'punya peminjaman' => $this->references('borrowing_items', 'catalog_item_id', $ids, fn ($query) => $query->where('borrowing_type', '<>', BorrowingItem::TYPE_REQUEST)),
            'punya permintaan' => $this->references('borrowing_items', 'catalog_item_id', $ids, fn ($query) => $query->where('borrowing_type', BorrowingItem::TYPE_REQUEST)),
            'punya saldo stok' => $this->references('stock_balances', 'catalog_item_id', $ids),
            'punya pergerakan stok' => $this->references('stock_movements', 'catalog_item_id', $ids),
            'fotonya dipakai data lain' => $this->sharedPhotos($ids),
        ];
    }

    /**
     * Stok awal, penambahan, dan koreksi boleh ikut terhapus, serah-terima tidak.
     *
     * @param  array<int, int>  $ids  id saldo
     * @return array<string, array<int, int>>
     */
    private function stockChecks(array $ids): array
    {
        $balances = DB::table('stock_balances')->whereIntegerInRaw('id', $ids)->pluck('id', 'catalog_item_id')->all();
        $items = array_keys($balances);

        $checks = [
            'pernah ada serah-terima' => $this->references('stock_movements', 'catalog_item_id', $items, fn ($query) => $query->where('type', StockMovementType::Handover)),
            'pernah diminta' => $this->references('borrowing_items', 'catalog_item_id', $items),
            'masih punya aset' => $this->references('assets', 'catalog_item_id', $items),
            'fotonya dipakai data lain' => $this->sharedPhotos($items),
        ];

        return array_map(fn (array $found): array => array_map(fn (int $item): int => $balances[$item], $found), $checks);
    }

    /**
     * @param  array<int, int>  $ids
     * @return array<int, int>
     */
    private function references(string $table, string $column, array $ids, ?callable $where = null): array
    {
        return DB::table($table)->whereIntegerInRaw($column, $ids)
            ->when($where !== null, $where)
            ->distinct()->pluck($column)->all();
    }

    /**
     * Jenis yang fotonya masih terpasang di aset, atau menjadi sampul jenis lain.
     *
     * @param  array<int, int>  $items
     * @return array<int, int>
     */
    private function sharedPhotos(array $items): array
    {
        return DB::table('photos')->whereIntegerInRaw('catalog_item_id', $items)
            ->where(fn ($query) => $query
                ->whereExists(fn ($assets) => $assets->from('assets')->whereColumn('assets.photo_id', 'photos.id'))
                ->orWhereExists(fn ($covers) => $covers->from('catalog_items')->whereColumn('catalog_items.photo_id', 'photos.id')
                    ->whereColumn('catalog_items.id', '<>', 'photos.catalog_item_id')))
            ->distinct()->pluck('catalog_item_id')->all();
    }

    /**
     * @param  array<int, int>  $ids
     * @return array<int, string>
     */
    private function names(BulkTarget $target, array $ids): array
    {
        $query = DB::table($target->value)->whereIntegerInRaw("{$target->value}.id", $ids)->orderBy("{$target->value}.id");

        return match ($target) {
            BulkTarget::Asset => $query->pluck('inventory_number', 'id')->all(),
            BulkTarget::Stock => $query->join('catalog_items', 'catalog_items.id', '=', 'stock_balances.catalog_item_id')
                ->pluck('catalog_items.name', 'stock_balances.id')->all(),
            default => $query->pluck('name', 'id')->all(),
        };
    }

    /** @param  array<int, int>  $ids */
    private function lock(BulkTarget $target, array $ids): void
    {
        // Urutan sama dengan StockRegistry: jenis katalog lebih dulu, lalu saldonya.
        if ($target === BulkTarget::Stock) {
            DB::table('catalog_items')->whereIn('id', DB::table('stock_balances')->whereIntegerInRaw('id', $ids)->select('catalog_item_id'))
                ->orderBy('id')->lockForUpdate()->pluck('id');
        }

        DB::table($target->value)->whereIntegerInRaw('id', $ids)->orderBy('id')->lockForUpdate()->pluck('id');
    }

    /**
     * @param  array<int, int>  $ids
     * @return array{array<int, object>, array<string, mixed>} [foto yang berkasnya dihapus, tambahan audit]
     */
    private function delete(BulkTarget $target, array $ids): array
    {
        if ($target === BulkTarget::CatalogItem) {
            return [$this->deleteCatalog($ids), []];
        }

        if ($target === BulkTarget::Stock) {
            $items = DB::table('stock_balances')->whereIntegerInRaw('id', $ids)->pluck('catalog_item_id')->all();
            $movements = DB::table('stock_movements')->whereIntegerInRaw('catalog_item_id', $items)->delete();
            DB::table('stock_balances')->whereIntegerInRaw('id', $ids)->delete();

            return [$this->deleteCatalog($items), ['catalog_item_ids' => $items, 'movements_deleted' => $movements]];
        }

        $photos = $target === BulkTarget::Asset
            ? DB::table('assets')->whereIntegerInRaw('id', $ids)->whereNotNull('photo_id')->distinct()->pluck('photo_id')->all()
            : [];

        DB::table($target->value)->whereIntegerInRaw('id', $ids)->delete();

        return [$this->deletePhotos($photos), []];
    }

    /**
     * @param  array<int, int>  $items
     * @return array<int, object>
     */
    private function deleteCatalog(array $items): array
    {
        DB::table('catalog_items')->whereIntegerInRaw('id', $items)->update(['photo_id' => null]);
        $files = DB::table('photos')->whereIntegerInRaw('catalog_item_id', $items)->get(['disk', 'path'])->all();
        DB::table('photos')->whereIntegerInRaw('catalog_item_id', $items)->delete();
        DB::table('catalog_items')->whereIntegerInRaw('id', $items)->delete();

        return $files;
    }

    /**
     * Hanya foto khusus aset yang tidak dipakai lagi. Foto model tetap.
     *
     * @param  array<int, int>  $ids
     * @return array<int, object>
     */
    private function deletePhotos(array $ids): array
    {
        $orphans = DB::table('photos')->whereIntegerInRaw('id', $ids)->whereNull('catalog_item_id')
            ->whereNotExists(fn ($assets) => $assets->from('assets')->whereColumn('assets.photo_id', 'photos.id'))
            ->whereNotExists(fn ($covers) => $covers->from('catalog_items')->whereColumn('catalog_items.photo_id', 'photos.id'))
            ->get(['id', 'disk', 'path']);
        DB::table('photos')->whereIntegerInRaw('id', $orphans->pluck('id')->all())->delete();

        return $orphans->all();
    }

    /**
     * Barisnya sudah terhapus, jadi galat berkas hanya dilaporkan.
     *
     * @param  array<int, object>  $files
     */
    private function discard(array $files): int
    {
        $failed = 0;

        foreach ($files as $file) {
            try {
                if (! Storage::disk($file->disk)->delete($file->path)) {
                    throw new RuntimeException("Berkas foto terhapus masih tertinggal: {$file->path}");
                }
            } catch (Throwable $exception) {
                report($exception);
                $failed++;
            }
        }

        return $failed;
    }
}
