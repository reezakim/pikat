<?php

namespace App\Console\Commands;

use App\Console\Concerns\MasukanCsv;
use App\Exceptions\WorkflowException;
use App\Models\Borrowing;
use App\Services\AssetImport;
use App\Support\CsvBerkas;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;

/** Laporan ke STDERR. Audit hanya mencatat pelaku dan jumlah, bukan isi CSV. */
class ImporAset extends Command
{
    use MasukanCsv;

    protected $signature = 'pikat:impor-aset
        {berkas : Berkas CSV, atau - untuk membaca dari stdin}
        {--dry-run : Tampilkan pratinjau dan galat tanpa menulis apa pun}
        {--buat-kategori : Buat kategori, lokasi, dan merek yang belum ada}
        {--izinkan-non-produksi : Izinkan di luar lingkungan produksi}
        {--yakin : Lanjutkan walau sudah ada transaksi}';

    protected $description = 'Buat aset dari CSV';

    public function handle(AssetImport $import): int
    {
        if (! $this->laravel->isProduction() && ! $this->option('izinkan-non-produksi')) {
            return $this->fails('Ditolak: lingkungan ini bukan produksi. Tambahkan --izinkan-non-produksi bila memang disengaja.');
        }

        if (! $this->option('yakin') && Borrowing::query()->exists()) {
            return $this->fails('Ditolak: sudah ada transaksi di sistem ini. Cadangkan dulu, lalu tambahkan --yakin bila memang disengaja.');
        }

        try {
            $rows = CsvBerkas::baca($this->readCsv(), AssetImport::COLUMNS);
            $plan = $import->plan($rows);
            $this->report($plan);

            if (in_array('error', array_column($plan['rows'], 'status'), true)) {
                return $this->fails('Ada galat. Tidak ada yang ditulis.');
            }

            if ($this->option('dry-run')) {
                $this->note('Pratinjau saja. Tidak ada yang ditulis.');

                return self::SUCCESS;
            }

            $result = $import->commit($rows, (bool) $this->option('buat-kategori'), $this->actor());
        } catch (WorkflowException $exception) {
            return $this->fails($exception->getMessage());
        } catch (QueryException) {
            // Pesan aslinya memuat isi CSV, jadi tidak diteruskan ke log.
            return $this->fails('Database menolak impor, mungkin ada perubahan yang bersamaan. Tidak ada yang ditulis. Jalankan --dry-run lagi.');
        }

        $this->note("{$result['created']} aset dibuat, {$result['catalog_created']} jenis katalog dibuat, {$result['skipped']} dilewati.");

        return self::SUCCESS;
    }

    /** @param  array<string, mixed>  $plan */
    private function report(array $plan): void
    {
        foreach ($plan['rows'] as $row) {
            $this->note("Baris {$row['line']}: ".match ($row['status']) {
                'new' => "baru | {$row['number']} | {$row['name']} | {$row['condition']->value} | {$row['operational']->value}".($row['verify'] ? ' | perlu verifikasi' : ''),
                'exists' => "sudah ada | {$row['number']} | {$row['name']} (tidak diubah)",
                default => "GALAT | {$row['name']} | {$row['reason']}",
            });
        }

        foreach ($plan['codes'] as $name => $code) {
            $this->note("Kode kategori {$name}: {$code}".(isset($plan['categories'][$name]) ? ' (kategori akan dibuat)' : ''));
        }

        foreach (['locations' => 'Lokasi', 'manufacturers' => 'Merek'] as $kind => $label) {
            foreach ($plan[$kind] as $name) {
                $this->note("{$label} akan dibuat: {$name}");
            }
        }

        $count = array_count_values(array_column($plan['rows'], 'status'));
        $this->note('Ringkasan: '.($count['new'] ?? 0).' baru, '.($count['exists'] ?? 0).' sudah ada, '.($count['error'] ?? 0)
            ." galat, {$plan['items']} jenis katalog baru.");
    }
}
