<?php

namespace App\Support;

/** Isi keranjang katalog siswa, dibaca ulang setiap kali dipakai. */
class Keranjang
{
    /** Batas teknis, bukan kebijakan pinjam: layanan peminjaman tetap memeriksa setiap barang. */
    public const MAKS_BARANG = 20;

    /**
     * Hanya kunci berupa id angka, satu unit per barang, paling banyak MAKS_BARANG.
     * Isi lama di sesi (sebelum keranjang dikunci) bisa berisi kunci apa saja.
     *
     * @param  array<array-key, mixed>  $isi
     * @return array<int, int> [catalog_item_id => 1]
     */
    public static function bersihkan(array $isi): array
    {
        $bersih = [];

        foreach (array_keys($isi) as $id) {
            if (count($bersih) >= self::MAKS_BARANG) {
                break;
            }

            if (ctype_digit((string) $id) && strlen((string) $id) <= 18) {
                $bersih[(int) $id] = 1;
            }
        }

        return $bersih;
    }

    /** @param  array<array-key, mixed>  $isi */
    public static function penuh(array $isi): bool
    {
        return count(self::bersihkan($isi)) >= self::MAKS_BARANG;
    }
}
