<?php

namespace App\Console\Commands;

use App\Exceptions\WorkflowException;
use App\Services\FreshReset;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Menghapus semua data operasional dan menyisakan akun Admin. Tidak bisa dibatalkan.
 *
 * Jangan dijadwalkan dan jangan dipanggil dari panel atau HTTP.
 */
class ResetBersih extends Command
{
    public const QUESTION = 'Ketik host APP_URL untuk melanjutkan';

    protected $signature = 'pikat:reset-bersih
        {--simpan-aset : Pertahankan kategori, katalog, aset, lokasi, merek, dan fotonya}
        {--yakin : Lewati pertanyaan, wajib bersama --konfirmasi-host}
        {--konfirmasi-host= : Host dari APP_URL, harus sama persis}
        {--izinkan-produksi : Izinkan di lingkungan produksi}
        {--dry-run : Tampilkan jumlah baris yang akan dihapus tanpa mengubah apa pun}';

    protected $description = 'Hapus semua data operasional dan sisakan akun Admin';

    public function handle(FreshReset $reset): int
    {
        if ($this->laravel->isProduction() && ! $this->option('izinkan-produksi')) {
            return $this->fails('Ditolak: ini lingkungan produksi. Tambahkan --izinkan-produksi bila memang disengaja.');
        }

        if ($reset->activeAdmins() === 0) {
            return $this->fails('Ditolak: tidak ada Admin aktif. Buat dulu dengan pikat:setup, supaya sistem tidak terkunci.');
        }

        $host = parse_url((string) config('app.url'), PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return $this->fails('Ditolak: APP_URL belum berisi alamat yang benar.');
        }

        $keepAssets = (bool) $this->option('simpan-aset');
        $this->line("Host APP_URL: {$host}");
        $this->line('Database: '.DB::connection()->getDatabaseName());
        $this->report('Akan dihapus', $reset->counts($keepAssets), true);
        $this->line("Dipertahankan: {$reset->admins()} akun Admin, peran, dan riwayat migrasi.".($keepAssets ? ' Aset dan katalog juga.' : ''));

        if ($keepAssets && ($units = $reset->unitsInTransaction()) > 0) {
            $this->warn("{$units} unit berstatus Sedang dipinjam atau Menunggu pemeriksaan akan kehilangan transaksinya. Statusnya tidak diubah, perbaiki di menu Aset.");
        }

        if ($this->option('dry-run')) {
            $this->info('Pratinjau saja. Tidak ada yang diubah.');

            return self::SUCCESS;
        }

        $this->warn('Buat cadangan DB dulu (pg_dump). Data yang dihapus tidak bisa dikembalikan tanpa cadangan:');
        $this->line('  sh scripts/backup.sh');
        $this->line('  docker compose exec -T db sh -c \'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Fc\' > cadangan.dump');

        if (! $this->confirmed($host)) {
            return self::FAILURE;
        }

        try {
            $result = $reset->run($keepAssets, $this->actor());
        } catch (WorkflowException $exception) {
            return $this->fails($exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);

            return $this->fails('Reset gagal dan semuanya dibatalkan. Data tidak berubah. Periksa log aplikasi.');
        }

        $this->report('Dihapus', $result['counts'], false);

        foreach ($result['warnings'] as $warning) {
            $this->warn($warning);
        }

        $this->info("Selesai. {$result['admins']} akun Admin tersisa dan harus masuk lagi.");

        return self::SUCCESS;
    }

    private function confirmed(string $host): bool
    {
        if ($this->option('yakin') || ! $this->input->isInteractive()) {
            if ($this->option('yakin') && $this->option('konfirmasi-host') === $host) {
                return true;
            }

            $this->error('Dibatalkan: tanpa pertanyaan, --yakin dan --konfirmasi-host yang sama dengan host APP_URL wajib diisi.');

            return false;
        }

        if ((string) $this->ask(self::QUESTION) === $host) {
            return true;
        }

        $this->error('Dibatalkan: host tidak cocok. Tidak ada yang diubah.');

        return false;
    }

    /** @param  array<string, array<string, int>>  $counts */
    private function report(string $title, array $counts, bool $perTable): void
    {
        $this->line("{$title}:");

        foreach ($counts as $group => $tables) {
            $this->line("  {$group}: ".array_sum($tables).' baris');

            foreach ($perTable ? $tables : [] as $table => $count) {
                $this->line("    {$table}: {$count}");
            }
        }
    }

    private function actor(): string
    {
        $user = function_exists('posix_geteuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? null) : null;

        return 'konsol'.($user === null ? '' : " ({$user})");
    }

    private function fails(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }
}
