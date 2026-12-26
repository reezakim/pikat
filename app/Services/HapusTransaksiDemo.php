<?php

namespace App\Services;

use App\Enums\BorrowingItemStatus;
use App\Enums\FollowUpStatus;
use App\Enums\OperationalStatus;
use App\Models\Approval;
use App\Models\Asset;
use App\Models\Borrowing;
use App\Models\BorrowingComponent;
use App\Models\BorrowingItem;
use App\Models\BorrowingSanction;
use App\Models\DueExtension;
use App\Models\FollowUp;
use App\Models\FollowUpMessage;
use App\Models\FollowUpPhoto;
use App\Models\Inspection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Menghapus transaksi demo beserta turunannya (pikat:demo-reset dan pikat:bersihkan-demo). Dipanggil dari konsol,
 * di dalam transaksi pemanggilnya. Unit yang masih tercatat di transaksi itu kembali Tersedia dengan kondisi saat
 * diserahkan, dan stok yang diserahkan kembali ke saldo.
 */
class HapusTransaksiDemo
{
    /** @param  Collection<int, int>  $ids  id transaksi */
    public function hapus(Collection $ids): void
    {
        if ($ids->isEmpty()) {
            return;
        }

        $items = BorrowingItem::query()->whereIn('borrowing_id', $ids)->pluck('id');
        $this->pulihkanUnit($items);

        $movements = DB::table('stock_movements')->whereIn('borrowing_item_id', $items);
        $balances = (clone $movements)->distinct()->pluck('catalog_item_id');

        // Serah-terima demo dibatalkan bersama transaksinya. Saldo stok lain tidak ikut dihitung ulang.
        if ($balances->isNotEmpty()) {
            DB::statement('LOCK TABLE stock_balances IN SHARE ROW EXCLUSIVE MODE');
            $movements->delete();
            DB::table('stock_balances')->whereIn('catalog_item_id', $balances)->update(['quantity' => DB::raw('(SELECT COALESCE(SUM(gerak.quantity), 0)
                FROM stock_movements gerak WHERE gerak.catalog_item_id = stock_balances.catalog_item_id)')]);
        }

        $cases = FollowUp::query()->whereIn('borrowing_item_id', $items)->pluck('id');
        FollowUpMessage::query()->whereIn('follow_up_id', $cases)->delete();
        $photos = FollowUpPhoto::query()->whereIn('follow_up_id', $cases);
        $files = (clone $photos)->pluck('path')->all();
        $photos->delete();
        DB::afterCommit(fn () => Storage::disk(FollowUps::PHOTO_DISK)->delete($files));
        FollowUp::query()->whereKey($cases)->delete();
        DueExtension::query()->whereIn('borrowing_id', $ids)->delete();
        BorrowingSanction::query()->whereIn('borrowing_id', $ids)->delete();
        Inspection::query()->whereIn('borrowing_item_id', $items)->delete();
        BorrowingComponent::query()->whereIn('borrowing_item_id', $items)->delete();
        Approval::query()->whereIn('borrowing_id', $ids)->delete();
        BorrowingItem::query()->whereKey($items)->delete();
        Borrowing::query()->whereKey($ids)->delete();
    }

    /**
     * Hanya unit yang belum selesai di transaksi ini: masih dipinjam, belum diperiksa, rusak, atau ditutup Kaprog tanpa
     * perbaikan. Unit yang sesudahnya sudah diserahkan ke orang lain tidak disentuh.
     *
     * @param  Collection<int, int>  $items
     */
    private function pulihkanUnit(Collection $items): void
    {
        $belumSelesai = BorrowingItem::query()->whereKey($items)->whereNotNull('asset_id')
            ->where(fn (Builder $query) => $query
                ->whereIn('item_status', [
                    BorrowingItemStatus::Issued, BorrowingItemStatus::ReturnReceived,
                    BorrowingItemStatus::InspectionPending, BorrowingItemStatus::FollowUp,
                ])
                ->orWhereHas('followUp', fn (Builder $kasus) => $kasus->where('status', FollowUpStatus::WrittenOff)))
            ->with('checkoutInspection')->orderBy('asset_id')->get();

        foreach ($belumSelesai as $item) {
            $asset = Asset::query()->lockForUpdate()->findOrFail($item->asset_id);
            $dipakaiLagi = BorrowingItem::query()->where('asset_id', $asset->id)->where('id', '>', $item->id)
                ->whereNotIn('id', $items)->whereHas('checkoutInspection')->exists();

            if ($dipakaiLagi || $asset->operational_status === OperationalStatus::Ready) {
                continue;
            }

            $asset->update([
                'operational_status' => OperationalStatus::Ready,
                'condition_status' => $item->checkoutInspection?->condition_status ?? $asset->condition_status,
            ]);
        }
    }
}
