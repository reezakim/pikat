<?php

namespace App\Support\Survei;

/** Kolom tabel yang diturunkan dari jawaban: perangkat dan hasil uji coba. */
final class Turunan
{
    /**
     * @param  array<string, mixed>  $jawaban
     * @return array{perangkat: ?string, hasil_uji: ?string}
     */
    public static function dari(array $jawaban): array
    {
        return [
            'perangkat' => BankSurvei::PERANGKAT[$jawaban['perangkat'] ?? ''] ?? null,
            'hasil_uji' => BankSurvei::HASIL[$jawaban['hasil'] ?? ''] ?? null,
        ];
    }

    /**
     * Memisahkan jawaban bagian Identitas dari jawaban lain.
     *
     * @param  array<string, mixed>  $jawaban
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    public static function pisah(array $jawaban): array
    {
        $identitas = [];

        foreach (BankSurvei::pertanyaan() as $p) {
            if ($p['bagian'] !== BankSurvei::BAGIAN_IDENTITAS) {
                continue;
            }

            foreach ([$p['kunci'], $p['kunci'].'_lainnya'] as $kunci) {
                if (array_key_exists($kunci, $jawaban)) {
                    $identitas[$kunci] = $jawaban[$kunci];
                    unset($jawaban[$kunci]);
                }
            }
        }

        return [$identitas, $jawaban];
    }
}
