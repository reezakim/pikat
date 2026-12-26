<?php

namespace App\Services;

use App\Enums\BorrowingItemStatus;
use App\Models\BorrowingItem;
use App\Models\CatalogItem;
use App\Models\User;
use App\Support\KartuPinjam;
use App\Support\Ringkas;
use Illuminate\Support\Collection;

/**
 * Kelompok barang pinjaman untuk satu peminjam: kartunya, batas unitnya, dan yang sedang dipegang.
 * Peminjamnya selalu parameter wajib, karena siswa tidak boleh melihat unit khusus guru.
 *
 * Dipakai bersama oleh Katalog, pengajuan, persetujuan, dan tur demo, supaya hitungannya sama.
 */
class LoanGroups
{
    /** @return Collection<string, KartuPinjam> [kunci => kartu], urut nama */
    public function cards(User $peminjam): Collection
    {
        // Batas dan jam dibaca dari semua jenis terbuka, juga yang unitnya belum tampil karena perlu verifikasi.
        $open = CatalogItem::query()->openForLoan($peminjam)->orderBy('id')
            ->get(['id', 'name', 'kelompok_siswa', 'max_per_request', 'borrow_cutoff_time'])->groupBy($this->keyOf(...));

        return CatalogItem::query()->listed($peminjam)->withCardCounts($peminjam)->with(['category', 'type', 'manufacturer', 'coverPhoto'])
            ->orderBy('name')->orderBy('id')->get()
            ->groupBy($this->keyOf(...))->toBase()
            ->map(function (Collection $items, string $key) use ($open, $peminjam): KartuPinjam {
                $first = $items->sortBy('id')->first();
                $rules = $open->get($key) ?? $items;

                return new KartuPinjam(
                    $key,
                    $first->kelompok_siswa ?? Ringkas::nama($first),
                    $first->kelompok_siswa,
                    $items,
                    // Batas per kelompok hanya untuk siswa. Bawaan hanya dipakai bila semua jenisnya kosong.
                    $peminjam->pinjamSepertiGuru() ? null : $rules->whereNotNull('max_per_request')->min('max_per_request') ?? (int) config('pikat.maks_unit_per_jenis'),
                    $rules->whereNotNull('borrow_cutoff_time')->sortBy('borrow_cutoff_time')->first(),
                );
            })
            ->sortBy(fn (KartuPinjam $card): string => mb_strtolower($card->nama), SORT_NATURAL);
    }

    /**
     * Menggabungkan jumlah per id jenis menjadi per kartu. Id mana pun dari satu kelompok menunjuk kartu yang sama.
     *
     * @param  array<int, int>  $quantities  [catalog_item_id => jumlah]
     * @param  Collection<string, KartuPinjam>  $cards
     * @return array{jumlah: array<string, int>, hilang: list<int>} jumlah per kunci kartu, dan id yang tidak lagi punya kartu
     */
    public function combine(array $quantities, Collection $cards): array
    {
        $keys = CatalogItem::query()->whereKey(array_keys($quantities))->get(['id', 'kelompok_siswa'])->keyBy('id')->map($this->keyOf(...));
        $result = ['jumlah' => [], 'hilang' => []];

        foreach ($quantities as $id => $quantity) {
            $key = $keys->get($id);

            if ($key === null || ! $cards->has($key)) {
                $result['hilang'][] = $id;

                continue;
            }

            $result['jumlah'][$key] = ($result['jumlah'][$key] ?? 0) + $quantity;
        }

        return $result;
    }

    /**
     * Unit yang diajukan, disetujui, atau dipinjam orang ini, dari semua transaksinya. Dikelompokkan menurut kelompok jenisnya sekarang.
     *
     * @return array<string, array{jumlah: int, nomor: list<string>}>
     */
    public function heldBy(User $peminjam): array
    {
        return BorrowingItem::query()->toBase()
            ->join('borrowings', 'borrowings.id', '=', 'borrowing_items.borrowing_id')
            ->join('catalog_items', 'catalog_items.id', '=', 'borrowing_items.catalog_item_id')
            ->where('borrowing_items.borrower_id', $peminjam->id)
            ->where('borrowing_items.borrowing_type', BorrowingItem::TYPE_LOAN)
            ->whereIn('borrowing_items.item_status', BorrowingItemStatus::heldValues())
            ->orderBy('borrowing_items.id')
            ->get(['catalog_items.id', 'catalog_items.kelompok_siswa', 'borrowings.transaction_number'])
            ->groupBy(fn (object $row): string => CatalogItem::groupKey($row->kelompok_siswa, $row->id))
            ->map(fn (Collection $rows): array => ['jumlah' => $rows->count(), 'nomor' => $rows->pluck('transaction_number')->unique()->values()->all()])
            ->all();
    }

    /**
     * Jenis yang unitnya boleh dipilih Toolman untuk tiap kelompok di satu pengajuan: jenis terbuka di kelompok yang sama,
     * ditambah jenis yang sudah tercatat di pengajuannya walau kini ditutup. Unitnya masih harus disaring dengan Asset::openTo().
     *
     * @param  Collection<int, BorrowingItem>  $items
     * @param  User  $peminjam  pemilik pengajuan, bukan Toolman yang memprosesnya
     * @return array<string, list<int>> [kunci kelompok => catalog_item_id]
     */
    public function choices(Collection $items, User $peminjam): array
    {
        $open = CatalogItem::query()->openForLoan($peminjam)->whereNotNull('kelompok_siswa')->get(['id', 'kelompok_siswa'])->groupBy($this->keyOf(...));

        return $items->toBase()->groupBy(fn (BorrowingItem $item): string => $item->groupKey())
            ->map(fn (Collection $same, string $key): array => $same->pluck('catalog_item_id')
                ->merge($open->get($key)?->pluck('id') ?? [])->unique()->values()->all())
            ->all();
    }

    private function keyOf(CatalogItem $item): string
    {
        return CatalogItem::groupKey($item->kelompok_siswa, $item->id);
    }
}
