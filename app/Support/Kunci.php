<?php

namespace App\Support;

/** Bentuk pembanding: tanpa spasi tepi, spasi tunggal, huruf kecil. Tidak pernah ditampilkan. */
final class Kunci
{
    public static function dari(?string $teks): string
    {
        return mb_strtolower(CsvBerkas::rapikan((string) $teks));
    }
}
