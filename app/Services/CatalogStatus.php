<?php

namespace App\Services;

use App\Enums\BorrowingItemStatus;
use App\Models\BorrowingItem;
use App\Models\User;
use App\Support\Waktu;
use Illuminate\Support\Carbon;

/** Keadaan barang di katalog: yang dipegang seorang siswa, dan siapa yang sedang meminjam. */
class CatalogStatus
{
    /**
     * Barang yang sudah diajukan, disetujui, atau dipinjam siswa.
     *
     * @return array<int, string> [catalog_item_id => nomor transaksi]
     */
    public function heldBy(User $student): array
    {
        return BorrowingItem::query()->toBase()
            ->join('borrowings', 'borrowings.id', '=', 'borrowing_items.borrowing_id')
            ->where('borrowing_items.borrower_id', $student->id)
            ->where('borrowing_items.borrowing_type', BorrowingItem::TYPE_LOAN)
            ->whereIn('borrowing_items.item_status', BorrowingItemStatus::heldValues())
            ->pluck('borrowings.transaction_number', 'borrowing_items.catalog_item_id')
            ->all();
    }

    /**
     * Peminjam yang barangnya sudah diserahkan. Hanya nama, kelas, dan tenggat, sudah berupa teks.
     *
     * @param  array<int, int>  $catalogItemIds
     * @return array<int, list<string>>
     */
    public function borrowers(array $catalogItemIds): array
    {
        if (! config('pikat.show_borrower')) {
            return [];
        }

        // Lewat model, supaya nama peminjam dari ruang demo lain tidak tampil (P35).
        return BorrowingItem::query()->toBase()
            ->join('borrowings', 'borrowings.id', '=', 'borrowing_items.borrowing_id')
            ->join('users', 'users.id', '=', 'borrowings.user_id')
            ->whereIn('borrowing_items.catalog_item_id', $catalogItemIds)
            ->where('borrowing_items.item_status', BorrowingItemStatus::Issued->value)
            ->orderBy('borrowings.approved_due_at')->orderBy('borrowing_items.id')
            ->get(['borrowing_items.catalog_item_id', 'users.name', 'users.class_name', 'borrowings.approved_due_at'])
            ->groupBy('catalog_item_id')
            ->map(fn ($rows) => $rows->map(fn ($row): string => implode(', ', array_filter([
                $row->name,
                $row->class_name,
                $row->approved_due_at === null ? null : 'sampai '.Waktu::tampil(Carbon::parse($row->approved_due_at, 'UTC')),
            ])))->values()->all())
            ->all();
    }
}
