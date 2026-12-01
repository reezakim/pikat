<?php

namespace App\Services;

use App\Enums\BorrowingType;
use App\Enums\ConditionStatus;
use App\Enums\InspectionResult;
use App\Enums\InspectionType;
use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/** Ringkasan riwayat siswa, dihitung dari data transaksi. */
class StudentHistory
{
    /** Peminjaman yang pernah disetujui. Minta tidak dihitung. */
    public function borrowedCount(User $student): int
    {
        return Borrowing::query()->whereBelongsTo($student)->where('type', BorrowingType::Loan)->whereNotNull('approved_at')->count();
    }

    /** @return LengthAwarePaginator<int, BorrowingItem> */
    public function items(User $student): LengthAwarePaginator
    {
        return $this->base($student)->latest('id')->paginate(10);
    }

    /**
     * Diterima fisik setelah tenggat yang disetujui, tanpa toleransi.
     *
     * @return Builder<BorrowingItem>
     */
    public function late(User $student): Builder
    {
        return $this->base($student)->whereExists(fn ($query) => $query->selectRaw('1')
            ->from('inspections')
            ->join('borrowings', 'borrowings.id', '=', 'borrowing_items.borrowing_id')
            ->whereColumn('inspections.borrowing_item_id', 'borrowing_items.id')
            ->where('inspections.inspection_type', InspectionType::Return->value)
            ->whereColumn('inspections.received_at', '>', 'borrowings.approved_due_at'))
            ->latest('id');
    }

    /**
     * Diserahkan dalam kondisi layak, kembali rusak.
     *
     * @return Builder<BorrowingItem>
     */
    public function damaged(User $student): Builder
    {
        return $this->base($student)
            ->with(['followUp.resolver', 'followUp.asset'])
            ->whereHas('returnInspection', fn (Builder $query) => $query->where('overall_result', InspectionResult::Damaged->value))
            ->whereHas('checkoutInspection', fn (Builder $query) => $query->whereIn('condition_status', [
                ConditionStatus::Good->value, ConditionStatus::Fair->value,
            ]))
            ->latest('id');
    }

    /** @return Builder<BorrowingItem> */
    private function base(User $student): Builder
    {
        return BorrowingItem::query()
            ->whereHas('borrowing', fn (Builder $query) => $query->where('user_id', $student->id))
            ->with(['borrowing', 'catalogItem', 'asset', 'returnInspection']);
    }
}
