<?php

namespace App\Support\Survei;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Angka ringkasan halaman Masukan, dihitung langsung dari respons yang tersaring. */
final class RingkasanSurvei
{
    /**
     * @return array{jumlah: int, sendiri: ?float, hasil_n: int, kemudahan: list<array{kunci: string, judul: string, negatif: bool, rata: ?float, n: int}>, manfaat: list<array{kunci: string, judul: string, negatif: bool, rata: ?float, n: int}>}
     */
    public static function hitung(Builder $query): array
    {
        $angka = fn (string $kunci): string => "CASE WHEN jsonb_typeof(jawaban->'{$kunci}') = 'number' THEN (jawaban->>'{$kunci}')::numeric END";

        $kolom = [
            'COUNT(*) AS jumlah',
            'COUNT(hasil_uji) AS hasil_n',
            "COUNT(*) FILTER (WHERE hasil_uji = 'sendiri') AS sendiri",
        ];

        foreach ([...BankSurvei::KEMUDAHAN, ...BankSurvei::MANFAAT] as $kunci) {
            $kolom[] = "AVG({$angka($kunci)}) AS {$kunci}_rata";
            $kolom[] = "COUNT({$angka($kunci)}) AS {$kunci}_n";
        }

        $baris = $query->clone()->reorder()->toBase()->select(DB::raw(implode(', ', $kolom)))->first();
        $hasilN = (int) $baris->hasil_n;
        $soal = BankSurvei::perKunci();

        $butir = fn (array $daftar): array => array_map(fn (string $kunci): array => [
            'kunci' => $kunci,
            'judul' => $soal[$kunci]['judul'],
            'negatif' => $soal[$kunci]['negatif'],
            'rata' => $baris->{"{$kunci}_rata"} === null ? null : round((float) $baris->{"{$kunci}_rata"}, 2),
            'n' => (int) $baris->{"{$kunci}_n"},
        ], $daftar);

        return [
            'jumlah' => (int) $baris->jumlah,
            'sendiri' => $hasilN === 0 ? null : round(100 * (int) $baris->sendiri / $hasilN, 1),
            'hasil_n' => $hasilN,
            'kemudahan' => $butir(BankSurvei::KEMUDAHAN),
            'manfaat' => $butir(BankSurvei::MANFAAT),
        ];
    }
}
