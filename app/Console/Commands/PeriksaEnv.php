<?php

namespace App\Console\Commands;

use App\Support\Push;
use App\Support\Realtime;
use Illuminate\Console\Command;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Str;

/**
 * Memeriksa .env sebelum container menyalakan aplikasi (docker/entrypoint.sh), supaya salah isi berhenti
 * dengan pesan yang jelas, bukan galat 400 atau 500 tanpa petunjuk.
 *
 * Yang diperiksa adalah nilai yang benar-benar dipakai Laravel (config), termasuk yang ditimpa compose.
 */
class PeriksaEnv extends Command
{
    /** Label host yang berasal dari contoh di template, bukan alamat sebenarnya. */
    private const PLACEHOLDER_LABEL = ['domainmu', 'ganti', 'domain-sekolah', 'domain-demo', 'nama-sekolah'];

    private const PLACEHOLDER_AKHIRAN = 'contoh.sch.id';

    protected $signature = 'pikat:periksa-env';

    protected $description = 'Periksa isi .env (APP_KEY, APP_URL, APP_DEBUG, kunci Reverb dan VAPID) sebelum aplikasi dijalankan';

    /** @var list<string> */
    private array $galat = [];

    /** @var list<string> */
    private array $peringatan = [];

    public function handle(): int
    {
        $env = (string) $this->laravel->environment();
        $debug = (bool) config('app.debug');

        $this->periksaKunci();
        $host = $this->periksaUrl($env);

        if ($debug && $env !== 'local') {
            $this->galat[] = "APP_DEBUG=true di APP_ENV={$env} menampilkan isi galat dan konfigurasi ke pengunjung. Isi: APP_DEBUG=false";
        }

        $this->periksaRealtime();
        $this->periksaPush($host);
        $this->periksaKunciGanda();

        foreach ($this->peringatan as $pesan) {
            $this->warn("Peringatan: {$pesan}");
        }

        if ($this->galat !== []) {
            foreach ($this->galat as $pesan) {
                $this->error($pesan);
            }
            $this->error('pikat:periksa-env gagal. Perbaiki .env, lalu: docker compose up -d --force-recreate app');

            return self::FAILURE;
        }

        $this->line(sprintf('pikat:periksa-env lulus: env=%s, host=%s, debug=%s', $env, $host, $debug ? 'true' : 'false'));

        return self::SUCCESS;
    }

    private function periksaKunci(): void
    {
        $kunci = (string) config('app.key');
        $contoh = 'APP_KEY=base64:... dari: echo "base64:$(openssl rand -base64 32)", atau jalankan bin/siapkan-env';

        if ($kunci === '') {
            $this->galat[] = "APP_KEY kosong. Isi: {$contoh}";

            return;
        }

        $mentah = Str::startsWith($kunci, 'base64:') ? base64_decode(Str::after($kunci, 'base64:'), true) : $kunci;

        if ($mentah === false || ! Encrypter::supported($mentah, (string) config('app.cipher'))) {
            $this->galat[] = "APP_KEY tidak valid. Isi: {$contoh}";
        }
    }

    private function periksaUrl(string $env): ?string
    {
        $url = trim((string) config('app.url'));
        $contoh = $env === 'production' ? 'https://domain-sekolah' : 'http://localhost:8080';

        if ($url === '') {
            $this->galat[] = "APP_URL kosong. Isi alamat yang dibuka pengguna, tanpa garis miring di akhir. Contoh: APP_URL={$contoh}";

            return null;
        }

        // Skema dibaca dari teksnya: parse_url('https://') gagal seluruhnya, dan parse_url('host:8080') menganggap port.
        $skema = preg_match('#\A([a-z][a-z0-9+.-]*)://#i', $url, $cocok) === 1 ? strtolower($cocok[1]) : null;
        $host = parse_url($url, PHP_URL_HOST);

        if (! in_array($skema, ['http', 'https'], true)) {
            $sisa = $skema === null ? trim($url, '/') : (is_string($host) && $host !== '' ? $host : null);
            $saran = $env === 'production' && $sisa !== null ? "https://{$sisa}" : $contoh;
            $this->galat[] = "APP_URL={$url} tidak diawali http:// atau https://, sehingga semua alamat ditolak (400). Contoh: APP_URL={$saran}";

            return null;
        }

        if (! is_string($host) || $host === '') {
            $this->galat[] = "APP_URL={$url} tidak memuat nama host. Contoh: APP_URL={$contoh}";

            return null;
        }

        $host = strtolower($host);

        if ($this->placeholder($host)) {
            $this->galat[] = "APP_URL={$url} masih berisi contoh dari template. Ganti dengan alamat sebenarnya: APP_URL={$skema}://<domain sekolah>";

            return $host;
        }

        if ($env === 'production' && $skema !== 'https') {
            if (config('session.secure') === false) {
                $this->peringatan[] = "APP_URL={$url} tanpa https di production (mode jaringan lokal, SESSION_SECURE_COOKIE=false). Kata sandi dan cookie terkirim tanpa enkripsi. Lihat docs/JARINGAN-LOKAL.md";
            } else {
                $this->galat[] = "APP_ENV=production butuh APP_URL https. Contoh: APP_URL=https://{$host}. Untuk jaringan lokal tanpa https, ikuti docs/JARINGAN-LOKAL.md (SESSION_SECURE_COOKIE=false)";
            }
        }

        return $host;
    }

    /** PIKAT_REALTIME=true tanpa kunci membuat setiap sinyal gagal, jadi dihentikan di sini. */
    private function periksaRealtime(): void
    {
        if (! Realtime::aktif()) {
            return;
        }

        $kosong = array_keys(array_filter([
            'REVERB_APP_ID' => config('broadcasting.connections.reverb.app_id'),
            'REVERB_APP_KEY' => config('broadcasting.connections.reverb.key'),
            'REVERB_APP_SECRET' => config('broadcasting.connections.reverb.secret'),
        ], blank(...)));

        if ($kosong !== []) {
            $this->galat[] = 'PIKAT_REALTIME=true tetapi '.implode(', ', $kosong).' kosong. Jalankan bin/siapkan-env realtime, atau isi: PIKAT_REALTIME=false';
        }

        if ($this->tanpaProfil('realtime')) {
            $this->peringatan[] = 'PIKAT_REALTIME=true tetapi COMPOSE_PROFILES di .env tidak memuat realtime, jadi container reverb tidak ikut menyala. Jalankan bin/siapkan-env realtime';
        }
    }

    /** PIKAT_PUSH=true tanpa kunci VAPID membuat semua pendaftaran dan pengiriman gagal, jadi dihentikan di sini. */
    private function periksaPush(?string $host): void
    {
        if (! Push::aktif()) {
            return;
        }

        $kosong = array_keys(array_filter([
            'VAPID_PUBLIC_KEY' => config('pikat.push.kunci_publik'),
            'VAPID_PRIVATE_KEY' => config('pikat.push.kunci_privat'),
        ], blank(...)));

        if ($kosong !== []) {
            $this->galat[] = 'PIKAT_PUSH=true tetapi '.implode(', ', $kosong).' kosong. Jalankan bin/siapkan-env push, atau isi: PIKAT_PUSH=false';
        }

        if ($host !== null && $host !== 'localhost' && ! Str::startsWith(Str::lower(trim((string) config('app.url'))), 'https://')) {
            $this->peringatan[] = 'PIKAT_PUSH=true tetapi APP_URL tanpa https. Browser HP menolak notifikasi di alamat http, jadi saklarnya tidak bisa dinyalakan';
        }

        if ($this->tanpaProfil('push')) {
            $this->peringatan[] = 'PIKAT_PUSH=true tetapi COMPOSE_PROFILES di .env tidak memuat push, jadi container worker tidak ikut menyala dan notifikasi HP tidak terkirim. Jalankan bin/siapkan-env push';
        }
    }

    /** False bila .env tidak terbaca, supaya tidak ada peringatan yang belum tentu benar. */
    private function tanpaProfil(string $profil): bool
    {
        $berkas = $this->laravel->environmentFilePath();

        return is_file($berkas) && is_readable($berkas)
            && preg_match('/^\s*COMPOSE_PROFILES\s*=.*\b'.$profil.'\b/m', (string) file_get_contents($berkas)) !== 1;
    }

    private function placeholder(string $host): bool
    {
        return Str::endsWith($host, self::PLACEHOLDER_AKHIRAN)
            || array_intersect(explode('.', $host), self::PLACEHOLDER_LABEL) !== [];
    }

    /** Laravel (phpdotenv) dan docker compose sama-sama memakai kemunculan terakhir. Baris lain menyesatkan penyunting. */
    private function periksaKunciGanda(): void
    {
        $berkas = $this->laravel->environmentFilePath();

        if (! is_file($berkas) || ! is_readable($berkas)) {
            return;
        }

        preg_match_all('/^\s*(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*=/m', (string) file_get_contents($berkas), $cocok);

        foreach (array_count_values($cocok[1]) as $kunci => $jumlah) {
            if ($jumlah > 1) {
                $this->peringatan[] = "{$kunci} ditulis {$jumlah} kali di .env. Hanya baris terakhir yang dipakai, jadi mengubah baris lain tidak berpengaruh. Sisakan satu.";
            }
        }
    }
}
