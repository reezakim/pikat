<?php

namespace App\Support\Survei;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Angka ringkasan halaman Masukan, dihitung langsung dari respons yang tersaring. */
final class RingkasanSurvei
{
    /**
     * @return array{jumlah: int, sus: ?float, sus_n: int, predikat: ?string, nps: ?int, nps_n: int, promotor: int, detraktor: int, sendiri: ?float, hasil_n: int, manfaat: list<array{kunci: string, judul: string, rata: ?float, n: int}>}
     */
    public static function hitung(Builder $query): array
    {
        $dasar = $query->clone()->reorder()->toBase();
        $angka = fn (string $kunci): string => "CASE WHEN jsonb_typeof(jawaban->'{$kunci}') = 'number' THEN (jawaban->>'{$kunci}')::numeric END";

        $kolom = [
            'COUNT(*) AS jumlah',
            'AVG(skor_sus) AS sus',
            'COUNT(skor_sus) AS sus_n',
            'COUNT(nps) AS nps_n',
            'COUNT(*) FILTER (WHERE nps >= 9) AS promotor',
            'COUNT(*) FILTER (WHERE nps <= 6) AS detraktor',
            'COUNT(hasil_uji) AS hasil_n',
            "COUNT(*) FILTER (WHERE hasil_uji = 'sendiri') AS sendiri",
        ];

        foreach (BankSurvei::MANFAAT as $kunci) {
            $kolom[] = "AVG({$angka($kunci)}) AS {$kunci}_rata";
            $kolom[] = "COUNT({$angka($kunci)}) AS {$kunci}_n";
        }

        $baris = $dasar->select(DB::raw(implode(', ', $kolom)))->first();
        $sus = $baris->sus === null ? null : round((float) $baris->sus, 1);
        $npsN = (int) $baris->nps_n;
        $hasilN = (int) $baris->hasil_n;
        $judul = BankSurvei::perKunci();

        return [
            'jumlah' => (int) $baris->jumlah,
            'sus' => $sus,
            'sus_n' => (int) $baris->sus_n,
            'predikat' => Sus::predikat($sus),
            // NPS = persen promotor (9-10) dikurangi persen detraktor (0-6), dibulatkan.
            'nps' => $npsN === 0 ? null : (int) round(100 * ((int) $baris->promotor - (int) $baris->detraktor) / $npsN),
            'nps_n' => $npsN,
            'promotor' => (int) $baris->promotor,
            'detraktor' => (int) $baris->detraktor,
            'sendiri' => $hasilN === 0 ? null : round(100 * (int) $baris->sendiri / $hasilN, 1),
            'hasil_n' => $hasilN,
            'manfaat' => array_map(fn (string $kunci): array => [
                'kunci' => $kunci,
                'judul' => $judul[$kunci]['judul'],
                'rata' => $baris->{"{$kunci}_rata"} === null ? null : round((float) $baris->{"{$kunci}_rata"}, 2),
                'n' => (int) $baris->{"{$kunci}_n"},
            ], BankSurvei::MANFAAT),
        ];
    }
}
