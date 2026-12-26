<?php

namespace App\Support;

/** Teks pencarian dipecah per kata, karena nama turunan memisahkan tipe, model, dan pabrikan dengan " - ". Tiap kata harus cocok. */
final class KataCari
{
    /** @return list<string> */
    public static function pisah(?string $teks): array
    {
        return preg_split('/\s+/', mb_substr(trim((string) $teks), 0, 100), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /** Pola ILIKE "mengandung kata ini". */
    public static function pola(string $kata): string
    {
        return '%'.addcslashes($kata, '%_\\').'%';
    }
}
