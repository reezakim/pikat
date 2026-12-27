<?php

namespace App\Support;

use App\Models\CatalogItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Nama jenis dan nomor inventaris dalam bentuk pendek, untuk semua layar selain menu Katalog dan Aset. Hanya tampilan. */
final class Ringkas
{
    /** "Switch - DGS-1100-08 - D-Link" menjadi "Switch DGS-1100-08 D-Link". Model dan pabrikan yang kosong tidak disebut. */
    public static function nama(CatalogItem $item): string
    {
        if ($item->type_id === null) {
            return $item->name;
        }

        // Dipotong dari nama turunan, jadi tipe dan pabrikan tidak perlu dimuat.
        $bagian = explode(' - '.(filled($item->model) ? $item->model : CatalogItem::TANPA_MODEL).' - ', $item->name, 2);

        if (count($bagian) < 2) {
            return $item->name;
        }

        return implode(' ', array_filter([$bagian[0], $item->model, $bagian[1] === CatalogItem::TANPA_PABRIKAN ? null : $bagian[1]], filled(...)));
    }

    /** Nama tipenya saja, tanpa model dan pabrikan. Jenis tanpa tipe memakai namanya. */
    public static function tipe(CatalogItem $item): string
    {
        return $item->type_id === null ? $item->name : Str::before($item->name, ' - ');
    }

    /** Nama pendek dengan spesifikasinya. */
    public static function lengkap(CatalogItem $item): string
    {
        if ($item->type_id === null) {
            return $item->fullName();
        }

        return self::nama($item).(filled($item->specification) ? " ({$item->specification})" : '');
    }

    /**
     * Nama untuk jenis yang tampil di satu daftar. Yang namanya kembar diberi spesifikasinya.
     *
     * @param  iterable<CatalogItem>  $items
     * @return array<int, string> [catalog_item_id => nama]
     */
    public static function daftarNama(iterable $items): array
    {
        $items = Collection::make($items)->unique('id')->keyBy('id');
        $nama = $items->map(self::nama(...));
        $jumlah = $nama->countBy(Kunci::dari(...));

        return $items->map(fn (CatalogItem $item, int $id): string => $jumlah[Kunci::dari($nama[$id])] > 1 ? self::lengkap($item) : $nama[$id])->all();
    }

    /**
     * "PIKAT-PERA-063–065, 070". Nomor tanpa pola awalan-angka ditulis utuh di depan, supaya tidak terbaca sebagai lanjutan awalan lain.
     *
     * @param  iterable<?string>  $nomor
     */
    public static function nomor(iterable $nomor): string
    {
        $utuh = [];
        $kelompok = [];

        foreach (Collection::make($nomor)->filter()->unique()->sort(SORT_NATURAL) as $satu) {
            if (preg_match('/^(.+-)(\d{1,9})$/', $satu, $cocok) === 1) {
                // Panjang angka ikut menjadi kunci: 9 dan 010 bukan urutan yang sama.
                $kelompok[$cocok[1].'|'.strlen($cocok[2])][] = $cocok[2];
            } else {
                $utuh[] = $satu;
            }
        }

        foreach ($kelompok as $kunci => $angka) {
            $utuh[] = substr($kunci, 0, strrpos($kunci, '|')).implode(', ', self::rentang($angka));
        }

        return implode(', ', $utuh);
    }

    /**
     * @param  list<string>  $angka  urut naik, sama panjang
     * @return list<string>
     */
    private static function rentang(array $angka): array
    {
        $hasil = [];

        foreach ($angka as $satu) {
            $akhir = array_key_last($hasil);

            if ($akhir !== null && (int) $satu === (int) $hasil[$akhir][1] + 1) {
                $hasil[$akhir][1] = $satu;
            } else {
                $hasil[] = [$satu, $satu];
            }
        }

        return array_map(fn (array $satu): string => $satu[0] === $satu[1] ? $satu[0] : "{$satu[0]}–{$satu[1]}", $hasil);
    }
}
