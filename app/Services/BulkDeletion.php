<?php

namespace App\Services;

use App\Enums\BulkTarget;
use App\Exceptions\WorkflowException;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Hapus massal, khusus Admin. Yang ditahan MeaningfulHistory tetap, sisanya dihapus dalam satu transaksi.
 *
 * Tabel hanya dari BulkTarget, tidak pernah dari masukan.
 */
class BulkDeletion
{
    public const AUDIT_ACTION = 'bulk.deleted';

    public function __construct(private AuditLogger $audit, private MeaningfulHistory $history, private AccountEraser $eraser) {}

    /**
     * Hanya membaca.
     *
     * @param  array<int, int>  $ids
     * @return array{deletable: array<int, string>, held: array<int, array{name: string, reason: string}>}
     */
    public function preview(BulkTarget $target, array $ids, User $actor): array
    {
        Gate::forUser($actor)->authorize('bulkDelete', $target->model());

        return $this->inspect($target, $ids, $actor);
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
                $actor = $this->lock($target, $ids, $actor);

                // Dinilai ulang di bawah kunci: keadaan bisa berubah sejak pratinjau dibuka.
                $plan = $this->inspect($target, $ids, $actor);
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
    private function inspect(BulkTarget $target, array $ids, User $actor): array
    {
        $names = $this->names($target, $ids);
        $reasons = [];

        foreach ($this->history->reasons($target, array_keys($names)) as $reason => $found) {
            foreach ($found as $id) {
                $reasons[$id][$reason] = $reason;
            }
        }

        // Akun sendiri selalu tersisa, jadi Admin aktif terakhir tidak mungkin ikut terhapus.
        if ($target === BulkTarget::User && isset($names[$actor->id])) {
            $reasons[$actor->id]['akun'] = 'akun Anda sendiri';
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
     * @param  array<int, int>  $ids
     * @return array<int, string>
     */
    private function names(BulkTarget $target, array $ids): array
    {
        $query = DB::table($target->value)->whereIntegerInRaw("{$target->value}.id", $ids)->orderBy("{$target->value}.id");

        return match ($target) {
            BulkTarget::Asset => $query->pluck('inventory_number', 'id')->all(),
            BulkTarget::User => $query->selectRaw("id, name || ' (' || username || ')' AS label")->pluck('label', 'id')->all(),
            BulkTarget::Stock => $query->join('catalog_items', 'catalog_items.id', '=', 'stock_balances.catalog_item_id')
                ->pluck('catalog_items.name', 'stock_balances.id')->all(),
            default => $query->pluck('name', 'id')->all(),
        };
    }

    /**
     * @param  array<int, int>  $ids
     * @return User pelaku, dibaca ulang bila akun ikut dikunci
     */
    private function lock(BulkTarget $target, array $ids, User $actor): User
    {
        if ($target === BulkTarget::User) {
            // Pelaku ikut dikunci: ia harus masih Admin aktif sampai transaksi selesai.
            $locked = User::query()->whereIntegerInRaw('id', [...$ids, $actor->id])->orderBy('id')->lockForUpdate()->get()->find($actor->id);
            Gate::forUser($locked)->authorize('bulkDelete', User::class);

            return $locked;
        }

        // Urutan sama dengan StockRegistry: jenis katalog lebih dulu, lalu saldonya.
        if ($target === BulkTarget::Stock) {
            DB::table('catalog_items')->whereIn('id', DB::table('stock_balances')->whereIntegerInRaw('id', $ids)->select('catalog_item_id'))
                ->orderBy('id')->lockForUpdate()->pluck('id');
        }

        DB::table($target->value)->whereIntegerInRaw('id', $ids)->orderBy('id')->lockForUpdate()->pluck('id');

        return $actor;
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

        if ($target === BulkTarget::User) {
            // Audit cukup menyimpan nama pengguna, seperti hapus tunggal.
            $usernames = DB::table('users')->whereIntegerInRaw('id', $ids)->orderBy('id')->pluck('username')->all();

            return [$this->eraser->erase($ids), ['names' => $usernames]];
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
