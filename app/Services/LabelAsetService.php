<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Pengelolaan antrean cetak dan status pemasangan stiker QR aset. */
class LabelAsetService
{
    public const MAKS_CETAK = 120;

    public const SLOT_PER_HALAMAN = 24;

    public function __construct(private AuditLogger $audit) {}

    /** @param  Collection<int, Asset>|Asset  $assets */
    public function masukkanAntrean(Collection|Asset $assets, User $actor): int
    {
        Gate::forUser($actor)->authorize('manageLabels', Asset::class);

        $ids = $this->kumpulkanId($assets);

        if ($ids === []) {
            return 0;
        }

        return DB::transaction(function () use ($ids, $actor): int {
            $waktu = now();
            $daftar = Asset::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            $diubah = 0;

            foreach ($daftar as $aset) {
                $sebelum = ['label_queued_at' => $aset->getRawOriginal('label_queued_at')];
                $aset->forceFill(['label_queued_at' => $waktu])->save();
                $this->audit->record('asset.label_queued', $aset, $actor, $sebelum, [
                    'label_queued_at' => $aset->getRawOriginal('label_queued_at'),
                ]);
                $diubah++;
            }

            return $diubah;
        });
    }

    /** @param  Collection<int, Asset>|Asset  $assets */
    public function keluarkanDariAntrean(Collection|Asset $assets, User $actor): int
    {
        Gate::forUser($actor)->authorize('manageLabels', Asset::class);

        $ids = $this->kumpulkanId($assets);

        if ($ids === []) {
            return 0;
        }

        return DB::transaction(function () use ($ids, $actor): int {
            $daftar = Asset::query()
                ->whereKey($ids)
                ->whereNotNull('label_queued_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $diubah = 0;

            foreach ($daftar as $aset) {
                $sebelum = ['label_queued_at' => $aset->getRawOriginal('label_queued_at')];
                $aset->forceFill(['label_queued_at' => null])->save();
                $this->audit->record('asset.label_unqueued', $aset, $actor, $sebelum, [
                    'label_queued_at' => null,
                ]);
                $diubah++;
            }

            return $diubah;
        });
    }

    /** @param  Collection<int, Asset>|Asset  $assets */
    public function tandaiTerpasang(Collection|Asset $assets, User $actor): int
    {
        Gate::forUser($actor)->authorize('manageLabels', Asset::class);

        $ids = $this->kumpulkanId($assets);

        if ($ids === []) {
            return 0;
        }

        return DB::transaction(function () use ($ids, $actor): int {
            $waktu = now();
            $daftar = Asset::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            $diubah = 0;

            foreach ($daftar as $aset) {
                $sebelum = [
                    'label_queued_at' => $aset->getRawOriginal('label_queued_at'),
                    'labeled_at' => $aset->getRawOriginal('labeled_at'),
                ];
                $aset->forceFill([
                    'labeled_at' => $waktu,
                    'label_queued_at' => null,
                ])->save();
                $this->audit->record('asset.labeled', $aset, $actor, $sebelum, [
                    'label_queued_at' => null,
                    'labeled_at' => $aset->getRawOriginal('labeled_at'),
                ]);
                $diubah++;
            }

            return $diubah;
        });
    }

    /**
     * @param  Collection<int, Asset>|Asset  $assets
     * @return list<int>
     */
    private function kumpulkanId(Collection|Asset $assets): array
    {
        if ($assets instanceof Asset) {
            return [$assets->id];
        }

        return $assets
            ->map(fn (Asset $aset): int => $aset->id)
            ->unique()
            ->values()
            ->all();
    }
}
