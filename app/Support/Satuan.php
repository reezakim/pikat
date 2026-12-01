<?php

namespace App\Support;

/** Jumlah selalu tampil dengan satuan dan keterangan kemasannya, misal "5 bungkus (@50 pcs)". */
class Satuan
{
    public static function teks(int $jumlah, ?string $satuan, ?string $kemasan = null): string
    {
        return trim("{$jumlah} {$satuan}").(filled($kemasan) ? " ({$kemasan})" : '');
    }
}
