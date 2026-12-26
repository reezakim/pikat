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

    public const VERIFIED_CONDITIONS = [ConditionStatus::Good, ConditionStatus::Fair, ConditionStatus::Damaged];

    public function __construct(private AuditLogger $audit, private PhotoManager $photos, private FollowUps $followUps) {}

    /** @param  array<string, mixed>  $data */
    public function create(array $data, User $actor): Asset
    {
        Gate::forUser($actor)->authorize('create', Asset::class);

        return DB::transaction(function () use ($data, $actor): Asset {
            $asset = new Asset($data);
            $this->refuseConsumable($asset);
            $this->validateStatus($asset);

            if (CatalogItem::query()->with('type')->find($asset->catalog_item_id)?->requiresVerification()) {
                $asset->forceFill(['needs_verification' => true]);
            }

            $this->markTeacherOnly($asset, $data);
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
            $this->markTeacherOnly($asset, $data);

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
            $this->followUps->resolve($asset, $actor, $data['pengganti'] ?? []);

            if (($data['unggah_foto'] ?? null) instanceof UploadedFile) {
                $this->photos->uploadForAsset($asset, $data['unggah_foto'], $actor);
            } elseif (filled($data['pilihan_foto'] ?? null)) {
                // 0 berarti ikut foto model.
                $this->photos->chooseForAsset($asset, (int) $data['pilihan_foto'] ?: null, $actor);
            }

            return $asset->refresh();
        });
    }

    /**
     * Unit "Terpasang tetap" menjadi "Tersedia", sekaligus menentukan siapa yang boleh meminjamnya.
     * Tanda "Perlu verifikasi" tidak dilepas, karena butuh orang yang melihat barangnya.
     *
     * @param  list<int>  $ids
     * @return array{changed: int, skipped: array<string, int>}
     */
    public function makeBorrowable(array $ids, bool $teacherOnly, User $actor): array
    {
        return $this->changePlacement($ids, OperationalStatus::PermanentPlacement, [
            'operational_status' => OperationalStatus::Ready,
            'khusus_guru' => $teacherOnly,
        ], $actor);
    }

    /**
     * Unit "Tersedia" menjadi "Terpasang tetap". Tanda khusus guru dibiarkan, dan ditanyakan lagi saat unitnya dibuka kembali.
     *
     * @param  list<int>  $ids
     * @return array{changed: int, skipped: array<string, int>}
     */
    public function makePermanent(array $ids, User $actor): array
    {
        return $this->changePlacement($ids, OperationalStatus::Ready, ['operational_status' => OperationalStatus::PermanentPlacement], $actor);
    }

    /**
     * Unit yang tidak memenuhi syarat dilewati dan dihitung per sebab, bukan menggagalkan semuanya.
     *
     * @param  list<int>  $ids
     * @param  array<string, mixed>  $changes
     * @return array{changed: int, skipped: array<string, int>}
     */
    private function changePlacement(array $ids, OperationalStatus $from, array $changes, User $actor): array
    {
        Gate::forUser($actor)->authorize('changePlacement', Asset::class);
        $ids = array_values(array_unique($ids));

        return DB::transaction(function () use ($ids, $from, $changes, $actor): array {
            $assets = Asset::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->with('activeAllocations')->get();
            $missing = count($ids) - $assets->count();
            $skipped = $missing > 0 ? ['Sudah dihapus' => $missing] : [];
            $changed = 0;

            foreach ($assets as $asset) {
                $reason = $this->placementBlock($asset, $from);

                if ($reason !== null) {
                    $skipped[$reason] = ($skipped[$reason] ?? 0) + 1;

                    continue;
                }

                $asset->forceFill($changes);
                $this->validateStatus($asset);
                $after = $asset->getDirty();
                $before = array_intersect_key($asset->getRawOriginal(), $after);
                $asset->save();
                $this->audit->record('asset.updated', $asset, $actor, $before, $after);
                $changed++;
            }

            return ['changed' => $changed, 'skipped' => $skipped];
        });
    }

    private function placementBlock(Asset $asset, OperationalStatus $from): ?string
    {
        return match (true) {
            ! $asset->is_active => 'Diarsipkan',
            $asset->activeAllocations->isNotEmpty() => 'Terikat peminjaman',
            $asset->operational_status !== $from => "Status {$asset->operational_status->getLabel()}",
            ! $asset->condition_status->isBorrowable() => "Kondisi {$asset->condition_status->getLabel()}",
            default => null,
        };
    }

    /**
     * Tandanya tidak fillable, jadi hanya berubah lewat layanan ini.
     *
     * @param  array<string, mixed>  $data
     */
    private function markTeacherOnly(Asset $asset, array $data): void
    {
        if (array_key_exists('khusus_guru', $data)) {
            $asset->forceFill(['khusus_guru' => (bool) $data['khusus_guru']]);
        }
    }

    /** Kondisi sudah dipastikan secara fisik. Catatan lama tidak pernah dihapus, catatan baru ditambahkan di bawahnya. */
    public function verify(Asset $asset, User $actor, ConditionStatus $condition, ?string $note = null): Asset
    {
        Gate::forUser($actor)->authorize('update', $asset);

        if (! in_array($condition, self::VERIFIED_CONDITIONS, true)) {
            throw new WorkflowException('Pilih kondisi Baik, Kurang baik, atau Rusak berat.');
        }

        $note = trim((string) $note);

        return DB::transaction(function () use ($asset, $actor, $condition, $note): Asset {
            $asset = Asset::query()->lockForUpdate()->findOrFail($asset->id);

            if (! $asset->needs_verification) {
                throw new WorkflowException('Aset ini sudah diverifikasi.');
            }

            $before = $this->verificationState($asset);
            // "Tersedia" mensyaratkan kondisi layak. Status lain dibiarkan.
            $status = $condition === ConditionStatus::Damaged && $asset->operational_status === OperationalStatus::Ready
                ? OperationalStatus::Unusable
                : $asset->operational_status;

            $asset->forceFill([
                'needs_verification' => false,
                'condition_status' => $condition,
                'operational_status' => $status,
                'notes' => $note === '' ? $asset->notes : ltrim($asset->notes."\nVerifikasi: ".$note, "\n"),
            ])->save();

            $this->audit->record('asset.verified', $asset, $actor, $before, [
                ...$this->verificationState($asset),
                'note' => $note === '' ? null : $note,
            ]);

            return $asset;
        });
    }

    /** @return array<string, mixed> */
    private function verificationState(Asset $asset): array
    {
        return [
            'needs_verification' => $asset->needs_verification,
            'condition_status' => $asset->condition_status->value,
            'operational_status' => $asset->operational_status->value,
        ];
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
