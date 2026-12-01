<?php

namespace App\Console\Commands;

use App\Exceptions\WorkflowException;
use App\Services\StudentImport;
use App\Support\CsvSiswa;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Symfony\Component\Console\Input\StreamableInputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Laporan ke STDERR. STDOUT hanya berisi kredensial, supaya aman dialihkan ke berkas.
 * Kata sandi tidak pernah masuk log atau audit log.
 */
class ImporSiswa extends Command
{
    protected $signature = 'pikat:impor-siswa
        {berkas : Berkas CSV, atau - untuk membaca dari stdin}
        {--dry-run : Tampilkan pratinjau dan galat tanpa menulis apa pun}';

    protected $description = 'Buat akun siswa dari CSV dengan kata sandi awal acak';

    public function handle(StudentImport $import): int
    {
        // Mode senyap menelan kredensial, sedangkan akunnya sudah terbuat.
        if ($this->output->getVerbosity() < OutputInterface::VERBOSITY_NORMAL) {
            return self::FAILURE;
        }

        try {
            $plan = $import->plan(CsvSiswa::baca($this->readCsv()));
            $this->report($plan);

            if (in_array('error', array_column($plan, 'status'), true)) {
                return $this->fails('Ada galat. Tidak ada akun yang dibuat.');
            }

            if ($this->option('dry-run')) {
                $this->note('Pratinjau saja. Tidak ada yang ditulis.');

                return self::SUCCESS;
            }

            $credentials = $import->commit($plan, $this->actor());
        } catch (WorkflowException $exception) {
            return $this->fails($exception->getMessage());
        } catch (QueryException) {
            // Pesan aslinya memuat hash kata sandi dan data siswa, jadi tidak diteruskan ke log.
            return $this->fails('Database menolak impor, mungkin ada akun yang dibuat bersamaan. Tidak ada akun yang dibuat. Jalankan --dry-run lagi.');
        }

        $this->printCredentials($credentials);
        $this->note(count($credentials).' akun dibuat.');

        return self::SUCCESS;
    }

    private function readCsv(): string
    {
        $path = (string) $this->argument('berkas');

        if ($path === '-') {
            $stream = $this->input instanceof StreamableInputInterface ? $this->input->getStream() : null;

            return (string) ($stream === null ? file_get_contents('php://stdin') : stream_get_contents($stream));
        }

        if (! is_file($path) || ! is_readable($path)) {
            throw new WorkflowException('Berkas tidak ditemukan atau tidak bisa dibaca.');
        }

        return (string) file_get_contents($path);
    }

    /** @param  list<array<string, mixed>>  $plan */
    private function report(array $plan): void
    {
        foreach ($plan as $row) {
            $this->note("Baris {$row['line']}: ".match ($row['status']) {
                'new' => "baru | {$row['name']} | {$row['class']} | {$row['username']}",
                'exists' => "sudah ada | {$row['name']} | {$row['class']} | {$row['username']} (tidak diubah)",
                default => "GALAT | {$row['name']} | {$row['class']} | {$row['reason']}",
            });
        }

        $count = array_count_values(array_column($plan, 'status'));
        $this->note('Ringkasan: '.($count['new'] ?? 0).' baru, '.($count['exists'] ?? 0).' sudah ada, '.($count['error'] ?? 0).' galat.');
    }

    /** @param  list<array{name: string, class: string, username: string, password: string}>  $credentials */
    private function printCredentials(array $credentials): void
    {
        if ($credentials === []) {
            return;
        }

        $stream = fopen('php://memory', 'r+b');
        fputcsv($stream, ['nama_lengkap', 'kelas', 'username', 'kata_sandi_awal'], ',', '"', '');

        foreach ($credentials as $row) {
            fputcsv($stream, [$this->plainCell($row['name']), $this->plainCell($row['class']), $row['username'], $row['password']], ',', '"', '');
        }

        rewind($stream);
        // RAW: tanda < di nama tidak dibaca sebagai format konsol.
        $this->output->write(stream_get_contents($stream), false, OutputInterface::OUTPUT_RAW);
        fclose($stream);
    }

    /** Isian yang diawali tanda rumus diberi petik, supaya tidak dijalankan Excel. */
    private function plainCell(string $value): string
    {
        return preg_match('/\A[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }

    private function actor(): string
    {
        $user = function_exists('posix_geteuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? null) : null;

        return 'konsol'.($user === null ? '' : " ({$user})");
    }

    private function note(string $message): void
    {
        $this->output->getErrorStyle()->writeln($message, OutputInterface::OUTPUT_RAW);
    }

    private function fails(string $message): int
    {
        $this->note($message);

        return self::FAILURE;
    }
}
