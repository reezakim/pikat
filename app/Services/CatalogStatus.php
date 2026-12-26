<?php

namespace App\Services;

use App\Enums\BorrowingItemStatus;
use App\Enums\RoleName;
use App\Models\BorrowingItem;
use App\Models\User;
use App\Support\KartuPinjam;
use App\Support\Waktu;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Siapa yang sedang meminjam barang di katalog. */
class CatalogStatus
{
    /**
     * Peminjam yang barangnya sudah diserahkan. Hanya nama, kelas atau peran, dan tenggat, sudah berupa teks.
     * Siswa tidak melihat peminjam unit khusus guru, sama dengan hitungan di kartunya.
     *
     * @param  Collection<string, KartuPinjam>  $cards
     * @return array<string, list<string>> [kunci kartu => teks per peminjam]
     */
    public function borrowers(Collection $cards, User $pembaca): array
    {
        if (! config('pikat.show_borrower')) {
            return [];
        }

        $keys = $cards->mapWithKeys(fn (KartuPinjam $card): array => array_fill_keys($card->jenis->modelKeys(), $card->kunci))->all();

        // Lewat model, supaya nama peminjam dari ruang demo lain tidak tampil (P35).
        return BorrowingItem::query()->toBase()
            ->join('borrowings', 'borrowings.id', '=', 'borrowing_items.borrowing_id')
            ->join('users', 'users.id', '=', 'borrowings.user_id')
            ->join('roles', 'roles.id', '=', 'users.role_id')
            ->join('assets', 'assets.id', '=', 'borrowing_items.asset_id')
            ->unless($pembaca->pinjamSepertiGuru(), fn ($query) => $query->where('assets.khusus_guru', false))
            ->whereIn('borrowing_items.catalog_item_id', array_keys($keys))
            ->where('borrowing_items.item_status', BorrowingItemStatus::Issued->value)
            ->orderBy('borrowings.approved_due_at')->orderBy('borrowing_items.id')
            ->get(['borrowing_items.catalog_item_id', 'users.name', 'users.class_name', 'roles.name as peran', 'borrowings.approved_due_at'])
            ->groupBy(fn (object $row): string => $keys[$row->catalog_item_id])
            ->map(fn (Collection $rows): array => $rows->map(fn ($row): string => implode(', ', array_filter([
                $row->name,
                User::keterangan(RoleName::from($row->peran), $row->class_name),
                $row->approved_due_at === null ? null : 'sampai '.Waktu::tampil(Carbon::parse($row->approved_due_at, 'UTC')),
            ])))->countBy()->map(fn (int $units, string $text): string => $units > 1 ? "{$text} ({$units} unit)" : $text)->values()->all())
            ->all();
    }
}
