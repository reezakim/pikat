<?php

namespace App\Console\Commands;

use App\Console\Concerns\MasukanCsv;
use App\Exceptions\WorkflowException;
use App\Services\StudentAccess;
use App\Support\CsvBerkas;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;

/** Laporan ke STDERR. Audit hanya mencatat jumlah dan pelaku, bukan isi CSV. */
class IzinSiswa extends Command
{
    use MasukanCsv;

    protected $signature = 'pikat:izin-siswa
        {berkas : Berkas CSV, atau - untuk membaca dari stdin}
        {--dry-run : Tampilkan pratinjau dan galat tanpa menulis apa pun}
        {--izinkan-non-produksi : Izinkan di luar lingkungan produksi}';

    protected $description = 'Buka jenis barang yang ada di CSV untuk siswa, dan tutup semua jenis lain';

    public function handle(StudentAccess $access): int
    {
        if (! $this->laravel->isProduction() && ! $this->option('izinkan-non-produksi')) {
            return $this->fails('Ditolak: lingkungan ini bukan produksi. Tambahkan --izinkan-non-produksi bila memang disengaja.');
        }

        try {
            $report = $access->run(CsvBerkas::baca($this->readCsv(), StudentAccess::COLUMNS), $this->actor(), (bool) $this->option('dry-run'));
        } catch (WorkflowException $exception) {
            return $this->fails($exception->getMessage());
        } catch (QueryException) {
            return $this->fails('Database menolak perubahan, mungkin ada impor lain yang bersamaan. Tidak ada yang ditulis. Jalankan --dry-run lagi.');
        }

        $this->reportRows($report['rows']);

        if ($report['failed']) {
            return $this->fails('Ada galat. Tidak ada yang ditulis.');
        }

        $this->reportChanges($report);

        if ($this->option('dry-run')) {
            $this->note('Pratinjau saja. Tidak ada yang ditulis.');
        }

        return self::SUCCESS;
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function reportRows(array $rows): void
    {
        foreach ($rows as $row) {
            $this->note("Baris {$row['line']}: ".match (true) {
                $row['reason'] !== null => "GALAT | {$row['name']} | {$row['reason']}",
                default => "cocok | {$row['name']} | {$row['opened']} jenis untuk siswa"
                    .($row['empty'] > 0 ? ", {$row['empty']} jenis tanpa unit aktif tetap ditutup" : ''),
            });
        }
    }

    /** @param  array<string, mixed>  $report */
    private function reportChanges(array $report): void
    {
        foreach (['opened' => 'Dibuka', 'closed' => 'Ditutup', 'updated' => 'Diatur'] as $key => $label) {
            foreach ($report[$key] as $name) {
                $this->note("{$label}: {$name}");
            }
        }

        foreach ($report['open'] as $item) {
            $this->note("Terbuka: {$item['name']} | {$item['text']}");
        }

        foreach ($report['open'] as $item) {
            if ($item['available'] === 0) {
                $this->note("PERINGATAN: {$item['name']} terbuka tetapi belum ada yang bisa ".($item['loan'] ? 'dipinjam' : 'diminta').': '.implode(', ', $item['causes']).'.');
            }
        }

        if ($report['incomplete'] !== []) {
            $this->note('PERINGATAN: kelengkapan belum diisi pada '.count($report['incomplete']).' jenis yang terbuka: '.implode(', ', $report['incomplete']).'.');
        }

        $loans = array_filter($report['open'], fn (array $item): bool => $item['loan']);
        $this->note('Unit berstatus Tersedia pada jenis yang terbuka: '.array_sum(array_column($loans, 'ready'))
            .', '.array_sum(array_column($loans, 'ready_verify')).' di antaranya perlu verifikasi. Bisa dipinjam sekarang: '.array_sum(array_column($loans, 'available')).'.');
        $this->note('maks_unit dan kelengkapan yang kosong tidak mengubah yang sudah diatur.');
        $this->note('Ringkasan: '.count($report['opened']).' dibuka, '.count($report['closed'])." ditutup, {$report['unchanged']} tidak berubah. Kelompok, batas, atau kelengkapan diatur: ".count($report['updated']).' jenis.');
    }
}
