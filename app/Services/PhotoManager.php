<?php

namespace App\Services;

use App\Exceptions\WorkflowException;
use App\Models\Asset;
use App\Models\CatalogItem;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Foto model dan foto aset. Bukan data pribadi, jadi di disk public, tetapi tetap diolah ulang.
 *
 * Urutan kunci: model, aset (urut id), lalu foto.
 */
class PhotoManager
{
    public const DISK = 'public';

    private const MAX_SIDE = 1200;

    public function __construct(private AuditLogger $audit, private ImageProcessor $images) {}

    /**
     * Menambah foto templat. Foto pertama otomatis menjadi sampul.
     *
     * @param  array<int, UploadedFile>  $files
     * @return array<int, Photo>
     */
    public function addToModel(CatalogItem $item, array $files, User $actor, ?string $caption = null): array
    {
        Gate::forUser($actor)->authorize('create', Photo::class);
        Gate::forUser($actor)->authorize('update', $item);

        if ($files === []) {
            throw new WorkflowException('Pilih minimal satu foto.');
        }

        return DB::transaction(function () use ($item, $files, $actor, $caption): array {
            $item = CatalogItem::query()->lockForUpdate()->findOrFail($item->id);
            $photos = array_map(fn (UploadedFile $file) => $this->store($file, $actor, $item, $caption), array_values($files));

            if ($item->photo_id === null) {
                $item->forceFill(['photo_id' => $photos[0]->id])->save();
            }

            $this->audit->record('photo.added', $item, $actor, null, [
                'photo_ids' => array_map(fn (Photo $photo) => $photo->id, $photos),
                'cover_photo_id' => $item->photo_id,
            ]);

            return $photos;
        });
    }

    public function setCover(CatalogItem $item, Photo $photo, User $actor): void
    {
        Gate::forUser($actor)->authorize('update', $photo);
        Gate::forUser($actor)->authorize('update', $item);

        DB::transaction(function () use ($item, $photo, $actor): void {
            $item = CatalogItem::query()->lockForUpdate()->findOrFail($item->id);
            $photo = $this->lockPhoto($photo->id);

            if ($photo->catalog_item_id !== $item->id) {
                throw new WorkflowException('Foto ini bukan foto model tersebut.');
            }

            $before = $item->photo_id;
            $item->forceFill(['photo_id' => $photo->id])->save();
            $this->audit->record('photo.cover_set', $item, $actor, ['cover_photo_id' => $before], ['cover_photo_id' => $photo->id]);
        });
    }

    /** Foto yang dipasang pada aset tidak boleh dihapus. Sampul yang dihapus mengosongkan sampul model. */
    public function delete(Photo $photo, User $actor): void
    {
        Gate::forUser($actor)->authorize('delete', $photo);

        DB::transaction(function () use ($photo, $actor): void {
            // Model dikunci lebih dulu, sesuai urutan kunci kelas ini.
            $covered = CatalogItem::query()->where('photo_id', $photo->id)->lockForUpdate()->get();
            $photo = $this->lockPhoto($photo->id);
            $used = $photo->assets()->count();

            if ($used > 0) {
                throw new WorkflowException("Dipakai {$used} aset. Lepas dulu fotonya dari aset tersebut.");
            }

            $covered->each(fn (CatalogItem $item) => $item->forceFill(['photo_id' => null])->save());
            $photo->delete();
            DB::afterCommit(fn () => Storage::disk($photo->disk)->delete($photo->path));
            $this->audit->record('photo.deleted', $photo, $actor, [
                'catalog_item_id' => $photo->catalog_item_id,
                'was_cover' => $covered->isNotEmpty(),
            ]);
        });
    }

    /**
     * Aksi massal: satu foto templat untuk banyak aset dari model yang sama.
     *
     * @param  array<int, int>  $assetIds
     */
    public function applyToAssets(array $assetIds, Photo $photo, User $actor): int
    {
        Gate::forUser($actor)->authorize('view', $photo);

        return DB::transaction(function () use ($assetIds, $photo, $actor): int {
            $assets = $this->lockAssets($assetIds, $actor);
            $models = $assets->pluck('catalog_item_id')->unique();

            if ($models->count() > 1) {
                throw new WorkflowException("Aset terpilih berasal dari {$models->count()} barang berbeda. Pilih aset dari satu barang saja.");
            }

            $photo = $this->lockPhoto($photo->id);

            if ($photo->catalog_item_id === null || $photo->catalog_item_id !== $models->first()) {
                throw new WorkflowException('Foto ini bukan foto model dari aset yang dipilih.');
            }

            $assets->each(fn (Asset $asset) => $this->assign($asset, $photo->id, $actor));

            return $assets->count();
        });
    }

    /** @param  array<int, int>  $assetIds */
    public function detachFromAssets(array $assetIds, User $actor): int
    {
        return DB::transaction(function () use ($assetIds, $actor): int {
            $assets = $this->lockAssets($assetIds, $actor);
            $assets->each(fn (Asset $asset) => $this->assign($asset, null, $actor));

            return $assets->count();
        });
    }

    /** Foto khusus satu aset. */
    public function uploadForAsset(Asset $asset, UploadedFile $file, User $actor): Photo
    {
        Gate::forUser($actor)->authorize('create', Photo::class);

        return DB::transaction(function () use ($asset, $file, $actor): Photo {
            $asset = $this->lockAssets([$asset->id], $actor)->first();
            $photo = $this->store($file, $actor);
            $this->assign($asset, $photo->id, $actor);

            return $photo;
        });
    }

    /** Pilihan di formulir aset: null berarti ikut foto model. */
    public function chooseForAsset(Asset $asset, ?int $photoId, User $actor): void
    {
        DB::transaction(function () use ($asset, $photoId, $actor): void {
            $asset = $this->lockAssets([$asset->id], $actor)->first();

            if ($photoId === $asset->photo_id) {
                return;
            }

            if ($photoId !== null && $this->lockPhoto($photoId)->catalog_item_id !== $asset->catalog_item_id) {
                throw new WorkflowException('Foto ini bukan foto model dari aset tersebut.');
            }

            $this->assign($asset, $photoId, $actor);
        });
    }

    private function assign(Asset $asset, ?int $photoId, User $actor): void
    {
        if ($asset->photo_id === $photoId) {
            return;
        }

        $before = $asset->photo_id;
        $asset->forceFill(['photo_id' => $photoId])->save();
        $this->audit->record('asset.photo_changed', $asset, $actor, ['photo_id' => $before], ['photo_id' => $photoId]);
    }

    /**
     * @param  array<int, int>  $ids
     * @return Collection<int, Asset>
     */
    private function lockAssets(array $ids, User $actor): Collection
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $assets = Asset::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();

        // Izin diperiksa juga saat daftar kosong, supaya penolakannya tidak bergantung pada isi pilihan.
        Gate::forUser($actor)->authorize('update', $assets->first() ?? new Asset);
        $assets->each(fn (Asset $asset) => Gate::forUser($actor)->authorize('update', $asset));

        if ($assets->isEmpty() || $assets->count() !== count($ids)) {
            throw new WorkflowException('Ada aset yang tidak ditemukan. Muat ulang halaman.');
        }

        return $assets;
    }

    private function lockPhoto(int $id): Photo
    {
        return Photo::query()->lockForUpdate()->find($id)
            ?? throw new WorkflowException('Foto sudah tidak ada. Muat ulang halaman.');
    }

    private function store(UploadedFile $file, User $actor, ?CatalogItem $item = null, ?string $caption = null): Photo
    {
        $jpeg = $this->images->toJpeg($file, self::MAX_SIDE);
        $disk = Storage::disk(self::DISK);
        $path = 'photos/'.Str::lower(Str::random(40)).'.jpg';

        if (! $disk->put($path, $jpeg)) {
            throw new WorkflowException('Foto gagal disimpan. Coba lagi.');
        }

        DB::afterRollBack(fn () => $disk->delete($path));

        return Photo::create([
            'disk' => self::DISK,
            'path' => $path,
            'caption' => filled($caption) ? Str::limit(trim($caption), 255, '') : null,
            'catalog_item_id' => $item?->id,
            'uploaded_by' => $actor->id,
        ]);
    }
}
