<?php

namespace App\Console\Commands;

use App\Console\Concerns\MasukanCsv;
use App\Exceptions\WorkflowException;
use App\Services\StockImport;
use App\Support\CsvBerkas;
use App\Support\Satuan;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;

/** Laporan ke STDERR. Audit hanya mencatat jumlah dan pelaku, bukan isi CSV. */
class ImporStok extends Command
{
    use MasukanCsv;

    protected $signature = 'pikat:impor-stok
        {berkas : Berkas CSV, atau - untuk membaca dari stdin}
        {--dry-run : Tampilkan pratinjau dan galat tanpa menulis apa pun}
        {--izinkan-non-produksi : Izinkan di luar lingkungan produksi}';

    protected $description = 'Buat jenis barang habis pakai dan stok awalnya dari CSV';

    public function handle(StockImport $import): int
    {
        if (! $this->laravel->isProduction() && ! $this->option('izinkan-non-produksi')) {
            return $this->fails('Ditolak: lingkungan ini bukan produksi. Tambahkan --izinkan-non-produksi bila memang disengaja.');
        }

        try {
            $plan = $import->plan(CsvBerkas::baca($this->readCsv(), StockImport::COLUMNS));
            $this->report($plan);

            if (in_array('error', array_column($plan, 'status'), true)) {
                return $this->fails('Ada galat. Tidak ada yang ditulis.');
            }

            if ($this->option('dry-run')) {
                $this->note('Pratinjau saja. Tidak ada yang ditulis.');

                return self::SUCCESS;
            }

            $result = $import->commit($plan, $this->actor());
        } catch (WorkflowException $exception) {
            return $this->fails($exception->getMessage());
        } catch (QueryException) {
            // Pesan aslinya memuat isi CSV, jadi tidak diteruskan ke log.
            return $this->fails('Database menolak impor, mungkin ada impor lain yang bersamaan. Tidak ada yang ditulis. Jalankan --dry-run lagi.');
        }

        $this->note("{$result['created']} stok awal dicatat, {$result['items']} jenis katalog dibuat, {$result['skipped']} dilewati.");

        return self::SUCCESS;
    }

    /** @param  list<array<string, mixed>>  $plan */
    private function report(array $plan): void
    {
        foreach ($plan as $row) {
            $jumlah = $row['quantity'] === null ? '-' : Satuan::teks($row['quantity'], $row['unit'], $row['unit_note']);

            $this->note("Baris {$row['line']}: ".match ($row['status']) {
                'new' => "baru | {$row['name']} | {$jumlah} | ".($row['creates_item'] ? 'jenis baru' : 'jenis sudah ada'),
                'exists' => "sudah ada | {$row['name']} | {$row['reference']} (tercatat {$row['recorded']}, di berkas {$row['quantity']}, tidak diubah)",
                default => "GALAT | {$row['name']} | {$row['reason']}",
            });
        }

        $count = array_count_values(array_column($plan, 'status'));
        $this->note('Ringkasan: '.($count['new'] ?? 0).' baru, '.($count['exists'] ?? 0).' sudah ada, '.($count['error'] ?? 0).' galat.');
    }
}
