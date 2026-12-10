<?php

namespace App\Support\Survei;

/** Kolom tabel yang diturunkan dari jawaban: skor SUS, NPS, perangkat, dan hasil uji coba. */
final class Turunan
{
    /**
     * @param  array<string, mixed>  $jawaban
     * @return array{skor_sus: ?float, nps: ?int, perangkat: ?string, hasil_uji: ?string}
     */
    public static function dari(array $jawaban): array
    {
        $nps = $jawaban['nps'] ?? null;

        return [
            'skor_sus' => Sus::skor(array_map(fn (string $kunci): mixed => $jawaban[$kunci] ?? null, BankSurvei::SUS)),
            'nps' => is_int($nps) && $nps >= 0 && $nps <= 10 ? $nps : null,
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
