<?php

namespace App\Support\Survei;

use App\Models\SurveyResponse;
use Illuminate\Database\Eloquent\Builder;

/**
 * CSV dengan kolom ekspor Tally (judul pertanyaan, Submission ID, Submitted at, field tersembunyi),
 * supaya respons dari aplikasi dan dari Tally bisa diolah bersama.
 */
final class EksporSurvei
{
    /** Field tersembunyi di tautan survei lama (sumber, peran, misi), ditambah catatan tur (P36). */
    public const TERSEMBUNYI = ['sumber', 'peran', 'misi_selesai', 'misi_total', 'tur_bab', 'tur_selesai'];

    /** @return list<string> */
    public static function judul(): array
    {
        return [
            'Submission ID', 'Respondent ID', 'Submitted at',
            ...array_column(BankSurvei::kolomTally(), 'kolom'),
            ...self::TERSEMBUNYI,
        ];
    }

    /** @return list<string> */
    public static function baris(SurveyResponse $respons): array
    {
        $jawaban = $respons->semuaJawaban();
        $isi = [
            $respons->tally_submission_id ?? "pikat-{$respons->id}",
            '',
            $respons->created_at?->utc()->format('Y-m-d H:i:s') ?? '',
        ];

        foreach (BankSurvei::kolomTally() as $p) {
            $nilai = $jawaban[$p['kunci']] ?? null;

            // Jawaban "Lainnya" diekspor sebagai teks yang ditulis responden, seperti pilihan "Other" di Tally.
            if ($p['lainnya'] !== null && $nilai === $p['lainnya'] && filled($jawaban[$p['kunci'].'_lainnya'] ?? null)) {
                $nilai = $jawaban[$p['kunci'].'_lainnya'];
            }

            $isi[] = is_array($nilai) ? implode(', ', $nilai) : (string) ($nilai ?? '');
        }

        return [
            ...$isi,
            $respons->sumber,
            $respons->peran_akun ?? '',
            (string) ($respons->misi_selesai ?? ''),
            (string) ($respons->misi_total ?? ''),
            $respons->tur_bab ?? '',
            match ($respons->tur_selesai) {
                true => 'ya',
                false => 'tidak',
                null => '',
            },
        ];
    }

    /** @param  resource  $aliran */
    public static function tulis(Builder $query, $aliran): void
    {
        // BOM supaya Excel membaca UTF-8.
        fwrite($aliran, "\xEF\xBB\xBF");
        fputcsv($aliran, self::judul(), ',', '"', '');

        $query->clone()->reorder()->orderBy('created_at')->orderBy('id')->chunk(200, function ($daftar) use ($aliran): void {
            foreach ($daftar as $respons) {
                fputcsv($aliran, array_map(self::aman(...), self::baris($respons)), ',', '"', '');
            }
        });
    }

    /** Isian yang diawali tanda rumus diberi petik, supaya tidak dijalankan Excel. */
    private static function aman(string $nilai): string
    {
        return preg_match('/\A[=+\-@\t\r]/', $nilai) === 1 ? "'".$nilai : $nilai;
    }
}
