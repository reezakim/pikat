<?php

namespace App\Console\Commands;

use App\Console\Concerns\MasukanCsv;
use App\Enums\OperationalStatus;
use App\Exceptions\WorkflowException;
use App\Models\Borrowing;
use App\Services\AssetImport;
use App\Services\AssetReclassification;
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
        {--buat-tipe : Buat tipe yang belum ada, di bawah kategori pada baris yang sama}
        {--perbarui : Hanya rapikan tipe, pabrikan, model, spesifikasi, kategori, dan tanda verifikasi aset yang sudah diimpor}
        {--status : Bersama --perbarui, pindahkan juga unit antara ready dan permanent_placement mengikuti berkas}
        {--izinkan-non-produksi : Izinkan di luar lingkungan produksi}
        {--yakin : Lanjutkan walau sudah ada transaksi}';

    protected $description = 'Buat atau rapikan aset dari CSV';

    public function handle(AssetImport $import, AssetReclassification $reclassification): int
    {
        if (! $this->laravel->isProduction() && ! $this->option('izinkan-non-produksi')) {
            return $this->fails('Ditolak: lingkungan ini bukan produksi. Tambahkan --izinkan-non-produksi bila memang disengaja.');
        }

        if ($this->option('status') && ! $this->option('perbarui')) {
            return $this->fails('--status hanya dipakai bersama --perbarui.');
        }

        if (! $this->option('yakin') && Borrowing::query()->exists()) {
            return $this->fails('Ditolak: sudah ada transaksi di sistem ini. Cadangkan dulu, lalu tambahkan --yakin bila memang disengaja.');
        }

        try {
            $rows = CsvBerkas::baca($this->readCsv(), AssetImport::COLUMNS);
            $options = [(bool) $this->option('buat-kategori'), (bool) $this->option('buat-tipe'), $this->actor()];

            if ($this->option('perbarui')) {
                return $this->finishUpdate($reclassification->run(
                    $rows, ...$options, dryRun: (bool) $this->option('dry-run'), withStatus: (bool) $this->option('status'),
                ));
            }

            $plan = $import->plan($rows);
            $this->report($plan);

            if (in_array('error', array_column($plan['rows'], 'status'), true)) {
                return $this->fails('Ada galat. Tidak ada yang ditulis.');
            }

            if ($this->option('dry-run')) {
                $this->note('Pratinjau saja. Tidak ada yang ditulis.');

                return self::SUCCESS;
            }

            $result = $import->commit($rows, ...$options);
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
                'new' => "baru | {$row['number']} | {$row['name']} | {$row['condition']->value} | {$row['operational']->value}".self::verifyNote($row),
                'exists' => "sudah ada | {$row['number']} | {$row['name']} (tidak diubah)",
                default => "GALAT | {$row['name']} | {$row['reason']}",
            });
        }

        foreach ($plan['codes'] as $name => $code) {
            $this->note("Kode kategori {$name}: {$code}".(isset($plan['categories'][$name]) ? ' (kategori akan dibuat)' : ''));
        }

        $this->reportMasters($plan, ['locations' => 'Lokasi', 'types' => 'Tipe', 'manufacturers' => 'Merek']);

        $count = array_count_values(array_column($plan['rows'], 'status'));
        $this->note('Ringkasan: '.($count['new'] ?? 0).' baru, '.($count['exists'] ?? 0).' sudah ada, '.($count['error'] ?? 0)
            ." galat, {$plan['items']} jenis katalog baru.");
    }

    /** @param  array<string, mixed>  $report */
    private function finishUpdate(array $report): int
    {
        $this->reportUpdate($report);

        if ($report['refused'] !== null) {
            return $this->fails($report['refused']);
        }

        if ($this->option('dry-run')) {
            if ($report['missing'] !== null) {
                $this->note("Sebelum eksekusi: {$report['missing']}");
            }

            $this->note('Pratinjau saja. Tidak ada yang ditulis.');

            return self::SUCCESS;
        }

        $this->note("{$report['updated']} aset diperbarui, {$report['catalog_created']} jenis katalog dibuat, {$report['skipped']} dilewati.");

        return self::SUCCESS;
    }

    /** @param  array<string, mixed>  $plan */
    private function reportUpdate(array $plan): void
    {
        foreach ($plan['rows'] as $row) {
            $this->note("Baris {$row['line']}: ".match ($row['status']) {
                'update' => "diperbarui | {$row['number']} | {$row['name']}".self::verifyNote([...$row, 'unidentified' => $row['kind']['unidentified']]).self::statusNote($row),
                'same' => "sudah sesuai | {$row['number']} | {$row['name']}",
                'skip' => 'dilewati | '.($row['number'] ?? $row['name'])." | {$row['reason']}",
                default => "GALAT | {$row['name']} | {$row['reason']}",
            }.($row['kept'] ? ' | dibiarkan: butuh verifikasi manusia' : ''));
        }

        $this->reportMasters($plan, ['categories' => 'Kategori', 'types' => 'Tipe', 'manufacturers' => 'Merek']);

        $rows = collect($plan['rows']);

        foreach ($rows->where('status', 'skip')->countBy('reason') as $reason => $total) {
            $this->note("Dilewati karena {$reason}: {$total}");
        }

        foreach ($rows->where('status', 'update')->whereNotNull('status_reason')->countBy('status_reason') as $reason => $total) {
            $this->note("Status tidak diubah karena {$reason}: {$total}");
        }

        foreach ($plan['moved'] as $status => $types) {
            ksort($types);
            $label = OperationalStatus::from($status)->getLabel();

            foreach ($types as $type => $total) {
                $this->note("Status menjadi {$label} ({$status}) | {$type}: {$total}");
            }

            $this->note("Status menjadi {$label} ({$status}) | jumlah: ".array_sum($types));
        }

        foreach ($plan['emptied'] as $name) {
            $this->note("Jenis lama menjadi tanpa unit (tidak dihapus): {$name}");
        }

        $count = $rows->countBy('status');
        $this->note('Ringkasan: '.$plan['updated'].' diperbarui, '.$count->get('same', 0).' sudah sesuai, '.$count->get('skip', 0).' dilewati, '
            .$count->get('error', 0)." galat, {$plan['catalog_created']} jenis katalog baru, ".count($plan['emptied']).' jenis lama tanpa unit, '
            .$rows->where('kept', true)->count().' dibiarkan: butuh verifikasi manusia.');
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  array<string, string>  $labels
     */
    private function reportMasters(array $plan, array $labels): void
    {
        foreach ($labels as $kind => $label) {
            foreach ($plan[$kind] as $name) {
                $this->note("{$label} akan dibuat: {$name}");
            }
        }

        foreach ($plan['warnings'] as $warning) {
            $this->note("PERINGATAN: {$warning}");
        }
    }

    /** @param  array<string, mixed>  $row */
    private static function statusNote(array $row): string
    {
        return match (true) {
            $row['move'] !== null => " | status menjadi {$row['move']->value}",
            $row['status_reason'] !== null => " | status tidak diubah, {$row['status_reason']}",
            default => '',
        };
    }

    /** @param  array<string, mixed>  $row */
    private static function verifyNote(array $row): string
    {
        return match (true) {
            $row['unidentified'] => ' | perlu verifikasi (pabrikan dan model kosong)',
            $row['verify'] => ' | perlu verifikasi',
            default => '',
        };
    }
}
