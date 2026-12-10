<?php

namespace App\Console\Commands;

use App\Console\Concerns\MasukanCsv;
use App\Exceptions\WorkflowException;
use App\Services\ImporSurveiTally as Layanan;
use App\Support\Survei\BankSurvei;
use App\Support\Survei\Sus;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;

/** Memasukkan respons survei dari ekspor CSV Tally (P33). Laporan ke STDERR. Aman dijalankan ulang. */
class ImporSurveiTally extends Command
{
    use MasukanCsv;

    protected $signature = 'pikat:impor-survei-tally
        {berkas : Berkas ekspor CSV Tally, atau - untuk membaca dari stdin}
        {--dry-run : Tampilkan pratinjau dan galat tanpa menulis apa pun}';

    protected $description = 'Masukkan respons survei Tally lama dengan sumber "tally"';

    public function handle(Layanan $layanan): int
    {
        try {
            $rencana = $layanan->rencana($this->readCsv());
            $this->laporkan($rencana);

            if (in_array('galat', array_column($rencana['baris'], 'status'), true)) {
                return $this->fails('Ada galat. Tidak ada respons yang dimasukkan.');
            }

            if ($this->option('dry-run')) {
                $this->note('Pratinjau saja. Tidak ada yang ditulis.');

                return self::SUCCESS;
            }

            $jumlah = $layanan->simpan($rencana, $this->actor());
        } catch (WorkflowException $galat) {
            return $this->fails($galat->getMessage());
        } catch (QueryException) {
            // Pesan aslinya memuat isi jawaban responden, jadi tidak diteruskan.
            return $this->fails('Database menolak impor. Tidak ada respons yang dimasukkan. Jalankan --dry-run lagi.');
        }

        $this->note("{$jumlah} respons dimasukkan.");

        return self::SUCCESS;
    }

    /** @param  array<string, mixed>  $rencana */
    private function laporkan(array $rencana): void
    {
        $judul = array_column(BankSurvei::pertanyaan(), 'kolom', 'kunci');

        $this->note(count($rencana['dikenali']).' kolom pertanyaan dikenali.');

        if ($rencana['tidak_dikenali'] !== []) {
            $this->note('Kolom tidak dikenali, disimpan apa adanya di "Kolom Tally lain": '.implode(' | ', $rencana['tidak_dikenali']));
        }

        if ($rencana['tanpa_kolom'] !== []) {
            $this->note('Pertanyaan tanpa kolom di berkas (dikosongkan): '.implode(' | ', array_map(fn (string $kunci): string => $judul[$kunci], $rencana['tanpa_kolom'])));
        }

        foreach ($rencana['baris'] as $baris) {
            $this->note("Baris {$baris['line']}: ".match ($baris['status']) {
                'baru' => "baru | {$baris['sid']} | ".$this->sus($baris),
                'ada' => "sudah diimpor | {$baris['sid']} (dilewati)",
                'ganda' => "ganda | {$baris['sid']} | {$baris['alasan']} (dilewati)",
                default => "GALAT | {$baris['sid']} | {$baris['alasan']}",
            });

            foreach ($baris['peringatan'] as $peringatan) {
                $this->note("  peringatan: {$peringatan}");
            }
        }

        $hitung = array_count_values(array_column($rencana['baris'], 'status'));
        $this->note('Ringkasan: '.($hitung['baru'] ?? 0).' baru, '.($hitung['ada'] ?? 0).' sudah diimpor, '
            .($hitung['ganda'] ?? 0).' ganda, '.($hitung['galat'] ?? 0).' galat.');
    }

    /** @param  array<string, mixed>  $baris */
    private function sus(array $baris): string
    {
        if ($baris['data']['skor_sus'] !== null) {
            return 'SUS '.Sus::tampil($baris['data']['skor_sus']);
        }

        $butir = array_map(fn (string $kunci): string => substr($kunci, 3), $baris['sus_kosong']);

        return $butir === [] ? 'SUS tidak dihitung' : 'SUS tidak lengkap (butir '.implode(', ', $butir).' kosong)';
    }
}
