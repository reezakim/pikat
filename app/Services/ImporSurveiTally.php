<?php

namespace App\Services;

use App\Exceptions\WorkflowException;
use App\Models\SurveyResponse;
use App\Support\Survei\BankSurvei;
use App\Support\Survei\EksporSurvei;
use App\Support\Survei\Turunan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Memasukkan ekspor CSV Tally "Evaluasi Aplikasi PIKAT" sebagai respons bersumber "tally" (P33).
 *
 * Kolom dicocokkan dengan judul pertanyaan di BankSurvei (huruf besar-kecil, tanda baca, dan spasi diabaikan).
 * Isi jawaban tidak diubah: pilihan disimpan sebagai teks aslinya. Kolom yang tidak dikenali dan nilai skala yang
 * bukan angka disimpan apa adanya di jawaban._lain, tidak dibuang. Submission ID mencegah impor ganda.
 */
class ImporSurveiTally
{
    private const SUBMISSION = 'Submission ID';

    private const WAKTU = 'Submitted at';

    /** Kolom Tally yang bukan jawaban dan tidak perlu disimpan. */
    private const ABAIKAN = ['Respondent ID'];

    public function __construct(private AuditLogger $audit) {}

    /**
     * Hanya membaca. Tiap baris berstatus baru, ada (sudah diimpor), ganda (dua kali di berkas), atau galat.
     *
     * @return array{baris: list<array<string, mixed>>, dikenali: list<string>, tidak_dikenali: list<string>, tanpa_kolom: list<string>}
     */
    public function rencana(string $csv): array
    {
        [$judul, $data] = $this->baca($csv);
        $peta = $this->petakan($judul);
        $sid = $peta['meta'][self::SUBMISSION] ?? null;

        if ($sid === null) {
            throw new WorkflowException('Kolom "Submission ID" tidak ada. Pakai berkas ekspor CSV dari Tally.');
        }

        $semuaId = array_values(array_filter(array_map(fn (array $baris): string => trim($baris['isi'][$sid] ?? ''), $data)));
        $sudahAda = array_flip(SurveyResponse::query()->whereIn('tally_submission_id', $semuaId)->pluck('tally_submission_id')->all());
        $dilihat = [];
        $hasil = [];

        foreach ($data as $baris) {
            $hasil[] = $this->rencanaBaris($baris, $peta, $sudahAda, $dilihat);
        }

        $dikenali = array_unique(array_values($peta['soal']));

        return [
            'baris' => $hasil,
            'dikenali' => array_values(array_map(fn (int $i): string => $judul[$i], array_keys($peta['soal']))),
            'tidak_dikenali' => array_values(array_map(fn (int $i): string => $judul[$i], $peta['lain'])),
            'tanpa_kolom' => array_values(array_diff(array_column(BankSurvei::kolomTally(), 'kunci'), $dikenali, array_values($peta['opsi_kunci']))),
        ];
    }

    /**
     * @param  array{baris: list<array<string, mixed>>}  $rencana
     * @return int jumlah respons yang dimasukkan
     */
    public function simpan(array $rencana, string $pelaku): int
    {
        $baru = array_values(array_filter($rencana['baris'], fn (array $baris): bool => $baris['status'] === 'baru'));

        if (in_array('galat', array_column($rencana['baris'], 'status'), true)) {
            throw new WorkflowException('Ada galat. Tidak ada respons yang dimasukkan.');
        }

        return DB::transaction(function () use ($baru, $rencana, $pelaku): int {
            // Impor lain yang berjalan bersamaan: yang sudah masuk dilewati, bukan digandakan.
            $sudahAda = array_flip(SurveyResponse::query()->whereIn('tally_submission_id', array_column($baru, 'sid'))
                ->lockForUpdate()->pluck('tally_submission_id')->all());
            $jumlah = 0;

            foreach ($baru as $baris) {
                if (isset($sudahAda[$baris['sid']])) {
                    continue;
                }

                SurveyResponse::create($baris['data']);
                $jumlah++;
            }

            $this->audit->record('survei.tally_diimpor', 'survey_responses', null, null, [
                'actor' => $pelaku,
                'dimasukkan' => $jumlah,
                'dilewati' => count($rencana['baris']) - $jumlah,
            ]);

            return $jumlah;
        });
    }

    /**
     * @param  array{soal: array<int, string>, opsi: array<int, array{0: string, 1: string}>, meta: array<string, int>, lain: list<int>}  $peta
     * @param  array<string, int>  $sudahAda
     * @param  array<string, int>  $dilihat
     * @return array<string, mixed>
     */
    private function rencanaBaris(array $baris, array $peta, array $sudahAda, array &$dilihat): array
    {
        $isi = $baris['isi'];
        $sid = trim($isi[$peta['meta'][self::SUBMISSION]] ?? '');
        $dasar = ['line' => $baris['line'], 'sid' => $sid, 'peringatan' => []];

        if ($sid === '') {
            return $dasar + ['status' => 'galat', 'alasan' => 'Submission ID kosong'];
        }

        if (mb_strlen($sid) > 64) {
            return $dasar + ['status' => 'galat', 'alasan' => 'Submission ID lebih dari 64 karakter'];
        }

        if (isset($dilihat[$sid])) {
            return $dasar + ['status' => 'ganda', 'alasan' => "Submission ID sama dengan baris {$dilihat[$sid]}"];
        }

        $dilihat[$sid] = $baris['line'];

        if (isset($sudahAda[$sid])) {
            return $dasar + ['status' => 'ada'];
        }

        $waktu = $this->waktu($isi[$peta['meta'][self::WAKTU] ?? -1] ?? '');

        if ($waktu === null) {
            return $dasar + ['status' => 'galat', 'alasan' => 'kolom "Submitted at" kosong atau bukan tanggal'];
        }

        $perKunci = BankSurvei::perKunci();
        $jawaban = [];
        $lain = [];
        $peringatan = [];

        foreach ($peta['soal'] as $posisi => $kunci) {
            $nilai = trim($isi[$posisi] ?? '');

            if ($nilai === '') {
                continue;
            }

            $p = $perKunci[$kunci];

            if ($p['jenis'] === 'skala' || $p['jenis'] === 'nps') {
                if (preg_match('/\A\d{1,2}\z/', $nilai) === 1 && (int) $nilai >= $p['min'] && (int) $nilai <= $p['max']) {
                    $jawaban[$kunci] = (int) $nilai;
                } else {
                    $lain[$peta['judul'][$posisi]] = $nilai;
                    $peringatan[] = "\"{$nilai}\" di kolom {$p['kolom']} bukan angka {$p['min']} sampai {$p['max']}, disimpan di kolom lain";
                }
            } elseif ($p['jenis'] === 'banyak') {
                $jawaban[$kunci] = array_values(array_filter(array_map(trim(...), explode(',', $nilai)), fn (string $isi): bool => $isi !== ''));
            } else {
                $jawaban[$kunci] = $nilai;
            }
        }

        // Kolom per pilihan ("Pertanyaan (Pilihan)"), dipakai bila kolom gabungannya tidak ada atau kosong.
        $dariOpsi = [];

        foreach ($peta['opsi'] as $posisi => [$kunci, $opsi]) {
            if (in_array(mb_strtolower(trim($isi[$posisi] ?? '')), ['true', '1', 'yes', 'ya'], true)) {
                $dariOpsi[$kunci][] = $opsi;
            }
        }

        $jawaban += $dariOpsi;

        foreach ($peta['lain'] as $posisi) {
            $nilai = trim($isi[$posisi] ?? '');

            if ($nilai !== '') {
                $lain[$peta['judul'][$posisi]] = $nilai;
            }
        }

        $tersembunyi = fn (string $nama): string => trim($isi[$peta['meta'][$nama] ?? -1] ?? '');
        $peran = $tersembunyi('peran');
        [$misiSelesai, $misiTotal] = [$tersembunyi('misi_selesai'), $tersembunyi('misi_total')];
        $misi = preg_match('/\A\d{1,3}\z/', $misiSelesai) === 1 && preg_match('/\A\d{1,3}\z/', $misiTotal) === 1 && (int) $misiSelesai <= (int) $misiTotal
            ? [(int) $misiSelesai, (int) $misiTotal] : [null, null];

        if ($peran !== '' && ! isset(SurveyResponse::PERAN[$peran])) {
            $peringatan[] = "peran \"{$peran}\" tidak dikenal, dikosongkan";
        }

        [$identitas, $sisa] = Turunan::pisah($jawaban);

        if ($lain !== []) {
            $sisa[BankSurvei::LAIN] = $lain;
        }

        $turunan = Turunan::dari($jawaban);

        return [
            ...$dasar,
            'status' => 'baru',
            'peringatan' => $peringatan,
            'sus_kosong' => array_values(array_filter(BankSurvei::SUS, fn (string $kunci): bool => ! isset($jawaban[$kunci]))),
            'data' => [
                'sumber' => 'tally',
                'peran_akun' => isset(SurveyResponse::PERAN[$peran]) ? $peran : null,
                'user_id' => null,
                'identitas' => (object) $identitas,
                'jawaban' => (object) $sisa,
                ...$turunan,
                'misi_selesai' => $misi[0],
                'misi_total' => $misi[1],
                'versi_aplikasi' => null,
                'tally_submission_id' => $sid,
                'created_at' => $waktu,
            ],
        ];
    }

    /** Waktu kirim Tally (UTC). */
    private function waktu(string $nilai): ?CarbonImmutable
    {
        $nilai = trim($nilai);

        if ($nilai === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($nilai, 'UTC')->utc();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  list<string>  $judul
     * @return array{soal: array<int, string>, opsi: array<int, array{0: string, 1: string}>, opsi_kunci: array<int, string>, meta: array<string, int>, lain: list<int>, judul: list<string>}
     */
    private function petakan(array $judul): array
    {
        $kenal = [];

        foreach (BankSurvei::kolomTally() as $p) {
            foreach ([$p['kolom'], $p['judul'], ...$p['alias']] as $nama) {
                $kenal[self::normal($nama)] ??= $p['kunci'];
            }
        }

        $meta = [];

        foreach ([self::SUBMISSION, self::WAKTU, ...self::ABAIKAN, ...EksporSurvei::TERSEMBUNYI] as $nama) {
            $meta[self::normal($nama)] = $nama;
        }

        $perKunci = BankSurvei::perKunci();
        $peta = ['soal' => [], 'opsi' => [], 'opsi_kunci' => [], 'meta' => [], 'lain' => [], 'judul' => $judul];

        foreach ($judul as $posisi => $nama) {
            $normal = self::normal($nama);

            if ($normal === '') {
                continue;
            }

            if (isset($meta[$normal])) {
                $peta['meta'][$meta[$normal]] ??= $posisi;

                continue;
            }

            if (isset($kenal[$normal]) && ! in_array($kenal[$normal], $peta['soal'], true)) {
                $peta['soal'][$posisi] = $kenal[$normal];

                continue;
            }

            // "Pertanyaan (Pilihan)": kolom centang per pilihan.
            if (preg_match('/\A(.+)\s\((.+)\)\z/su', trim($nama), $cocok) === 1 && isset($kenal[self::normal($cocok[1])])) {
                $kunci = $kenal[self::normal($cocok[1])];

                if ($perKunci[$kunci]['jenis'] === 'banyak') {
                    $peta['opsi'][$posisi] = [$kunci, trim($cocok[2])];
                    $peta['opsi_kunci'][$posisi] = $kunci;

                    continue;
                }
            }

            $peta['lain'][] = $posisi;
        }

        return $peta;
    }

    public static function normal(string $teks): string
    {
        $teks = mb_strtolower(str_replace("\u{A0}", ' ', $teks));

        return trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[^\p{L}\p{N}\s]+/u', '', $teks)));
    }

    /**
     * Isian boleh berisi baris baru (jawaban terbuka), jadi tidak memakai CsvBerkas.
     *
     * @return array{0: list<string>, 1: list<array{line: int, isi: list<string>}>}
     */
    private function baca(string $csv): array
    {
        if (str_starts_with($csv, "\xEF\xBB\xBF")) {
            $csv = substr($csv, 3);
        }

        if (! mb_check_encoding($csv, 'UTF-8')) {
            throw new WorkflowException('Berkas bukan UTF-8. Unduh ulang ekspor CSV dari Tally.');
        }

        $csv = str_replace(["\r\n", "\r"], "\n", $csv);
        $pertama = strtok(ltrim($csv), "\n") ?: '';
        $pemisah = substr_count($pertama, ';') > substr_count($pertama, ',') ? ';' : ',';
        $aliran = fopen('php://temp', 'r+b');
        fwrite($aliran, $csv);
        rewind($aliran);

        $judul = null;
        $data = [];
        $line = 1;

        while (true) {
            $mulai = ftell($aliran);
            $kolom = fgetcsv($aliran, null, $pemisah, '"', '');

            if ($kolom === false) {
                break;
            }

            $sekarang = $line;
            $line += substr_count($csv, "\n", $mulai, ftell($aliran) - $mulai);
            $kolom = array_map(fn (?string $isi): string => (string) $isi, $kolom);

            if (trim(implode('', $kolom)) === '') {
                continue;
            }

            if ($judul === null) {
                $judul = $kolom;

                continue;
            }

            $data[] = ['line' => $sekarang, 'isi' => $kolom];
        }

        fclose($aliran);

        if ($judul === null || $data === []) {
            throw new WorkflowException('Berkas tidak berisi baris data.');
        }

        return [$judul, $data];
    }
}
