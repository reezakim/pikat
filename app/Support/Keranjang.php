<?php

namespace App\Support;

/** Isi keranjang katalog siswa, dibaca ulang setiap kali dipakai. */
class Keranjang
{
    /** Batas teknis sekali ajukan, dihitung per unit. Batas pinjam per siswa tetap diperiksa layanan peminjaman. */
    public const MAKS_BARANG = 20;

    /**
     * Hanya kunci berupa id angka dengan jumlah bilangan bulat mulai dari 1, paling banyak MAKS_BARANG unit.
     * Isi lama di sesi selalu berjumlah 1, jadi tetap terbaca.
     *
     * @param  array<array-key, mixed>  $isi
     * @return array<int, int> [catalog_item_id => jumlah]
     */
    public static function bersihkan(array $isi): array
    {
        $bersih = [];
        $sisa = self::MAKS_BARANG;

        foreach ($isi as $id => $jumlah) {
            if ($sisa < 1) {
                break;
            }

            if (is_int($jumlah) && $jumlah > 0 && ctype_digit((string) $id) && strlen((string) $id) <= 18) {
                $bersih[(int) $id] = min($jumlah, $sisa);
                $sisa -= $bersih[(int) $id];
            }
        }

        return $bersih;
    }

    /** @param  array<array-key, mixed>  $isi */
    public static function penuh(array $isi): bool
    {
        return array_sum(self::bersihkan($isi)) >= self::MAKS_BARANG;
    }
}
