<?php

namespace App\Services;

use App\Enums\ConditionStatus;
use App\Enums\OperationalStatus;
use App\Exceptions\WorkflowException;
use App\Models\Asset;
use App\Models\CatalogItem;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Perubahan data aset di luar alur peminjaman. */
class AssetRegistry
{
    private const PROTECTED_FIELDS = ['catalog_item_id', 'condition_status', 'operational_status', 'is_active'];

    public function __construct(private AuditLogger $audit, private PhotoManager $photos, private FollowUps $followUps) {}

    /** @param  array<string, mixed>  $data */
    public function create(array $data, User $actor): Asset
    {
        Gate::forUser($actor)->authorize('create', Asset::class);

        return DB::transaction(function () use ($data, $actor): Asset {
            $asset = new Asset($data);
            $this->refuseConsumable($asset);
            $this->validateStatus($asset);
            $asset->save();
            $this->audit->record('asset.created', $asset, $actor, null, $asset->getAttributes());

            return $asset;
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(Asset $asset, array $data, User $actor): Asset
    {
        Gate::forUser($actor)->authorize('update', $asset);

        return DB::transaction(function () use ($asset, $data, $actor): Asset {
            $this->followUps->lockBorrowings($asset->id);
            $asset = Asset::query()->lockForUpdate()->findOrFail($asset->id);
            $asset->fill($data);

            if ($asset->isDirty('catalog_item_id')) {
                $this->refuseConsumable($asset);
            }

            if ($asset->isDirty(self::PROTECTED_FIELDS)) {
                if ($asset->activeAllocations()->exists()) {
                    throw new WorkflowException('Unit ini sedang terikat peminjaman. Kondisi, status, barang, dan arsip diubah lewat alur peminjaman.');
                }

                $this->validateStatus($asset);
            }

            // Foto model lama tidak ikut pindah ke model baru. Foto khusus aset tetap.
            if ($asset->isDirty('catalog_item_id') && $asset->photo_id !== null
                && Photo::query()->whereKey($asset->photo_id)->whereNotNull('catalog_item_id')->exists()) {
                $asset->forceFill(['photo_id' => null]);
            }

            $after = $asset->getDirty();
            $before = array_intersect_key($asset->getRawOriginal(), $after);
            $asset->save();

            if ($after !== []) {
                $this->audit->record('asset.updated', $asset, $actor, $before, $after);
            }

            // Kondisi kembali layak: kasus kerusakannya selesai, riwayatnya tetap.
            $this->followUps->resolve($asset, $actor);

            if (($data['unggah_foto'] ?? null) instanceof UploadedFile) {
                $this->photos->uploadForAsset($asset, $data['unggah_foto'], $actor);
            } elseif (filled($data['pilihan_foto'] ?? null)) {
                // 0 berarti ikut foto model.
                $this->photos->chooseForAsset($asset, (int) $data['pilihan_foto'] ?: null, $actor);
            }

            return $asset->refresh();
        });
    }

    /** Satu jenis barang berada di satu mode saja: habis pakai memakai stok, bukan unit. */
    private function refuseConsumable(Asset $asset): void
    {
        if (CatalogItem::query()->whereKey($asset->catalog_item_id)->where('is_consumable', true)->exists()) {
            throw new WorkflowException('Barang habis pakai dicatat di menu Stok, bukan sebagai aset.');
        }
    }

    private function validateStatus(Asset $asset): void
    {
        /** @var OperationalStatus $status */
        $status = $asset->operational_status;

        if ($status->isWorkflowManaged()) {
            throw new WorkflowException("Status \"{$status->getLabel()}\" hanya diatur lewat alur peminjaman.");
        }

        /** @var ConditionStatus $condition */
        $condition = $asset->condition_status;

        if ($status === OperationalStatus::Ready && ! $condition->isBorrowable()) {
            throw new WorkflowException('Unit "Tersedia" harus berkondisi Baik atau Kurang baik.');
        }
    }
}
