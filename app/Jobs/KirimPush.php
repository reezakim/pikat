<?php

namespace App\Jobs;

use App\Models\PushSubscription;
use App\Models\User;
use App\Services\LayananPush;
use App\Support\Demo\RuangScope;
use App\Support\EndpointPush;
use App\Support\IsiPush;
use App\Support\Push;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Satu notifikasi ke satu perangkat (P48), dikerjakan container worker.
 *
 * Isinya terenkripsi di tabel jobs dan failed_jobs, dan galatnya hanya menyebut host layanan dan kode jawabannya.
 */
class KirimPush implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public const ANTREAN = 'push';

    /** Kabar yang lebih tua dari ini sudah terbaca di lonceng, atau tidak berguna lagi. */
    public const MAKS_UMUR_MENIT = 15;

    private const JEDA = [10, 60];

    public int $tries = 3;

    public int $timeout = 30;

    public int $dibuat;

    public function __construct(public int $idLangganan, public int $idPengguna, public IsiPush $isi)
    {
        // Ditulis di sini, karena QUEUE_CONNECTION aplikasi tetap sync.
        $this->onConnection('database')->onQueue(self::ANTREAN);
        $this->dibuat = now()->getTimestamp();
    }

    public function handle(LayananPush $layanan): void
    {
        if (! Push::aktif() || now()->getTimestamp() - $this->dibuat > self::MAKS_UMUR_MENIT * 60) {
            return;
        }

        // Dibaca ulang: sejak dititipkan, perangkatnya bisa dimatikan atau berpindah akun, dan akunnya bisa diarsipkan.
        $langganan = PushSubscription::query()->whereKey($this->idLangganan)->where('user_id', $this->idPengguna)->first();

        if ($langganan === null || ! Push::berhak(User::query()->withoutGlobalScope(RuangScope::class)->find($this->idPengguna))) {
            return;
        }

        $host = EndpointPush::host($langganan->endpoint);

        if ($host === null) {
            $langganan->delete();
            Log::warning('Langganan notifikasi HP dihapus: alamatnya bukan layanan push yang dikenal.');

            return;
        }

        try {
            [$kode, $jeda] = $layanan->kirim($langganan, $this->isi);
        } catch (Throwable $galat) {
            // Pesan aslinya bisa memuat alamat atau kunci perangkat, dan mengulangnya tidak akan berhasil.
            $this->gagal('Notifikasi HP tidak bisa disusun: '.class_basename($galat).'.');

            return;
        }

        match (true) {
            $kode >= 200 && $kode < 300 => PushSubscription::query()->whereKey($langganan->getKey())->update(['last_success_at' => now()]),
            // Izinnya dicabut atau aplikasinya dihapus dari HP.
            in_array($kode, [404, 410], true) => PushSubscription::query()->whereKey($langganan->getKey())
                ->where('endpoint_hash', $langganan->endpoint_hash)->delete(),
            in_array($kode, [401, 403], true) => Log::error("Notifikasi HP ditolak {$host} ({$kode}): masalah kunci VAPID. Periksa VAPID_PUBLIC_KEY dan VAPID_PRIVATE_KEY, lihat docs/RUNBOOK.md, Notifikasi HP."),
            $kode === 0, $kode === 429, $kode >= 500 => $this->cobaLagi($host, $kode, $jeda),
            default => Log::warning("Notifikasi HP tidak diterima {$host} ({$kode})."),
        };
    }

    private function cobaLagi(string $host, int $kode, ?int $jeda): void
    {
        if ($this->attempts() >= $this->tries) {
            $this->gagal('Notifikasi HP gagal dikirim setelah '.$this->tries." kali: {$host} ".($kode === 0 ? 'tidak bisa dihubungi.' : "menjawab {$kode}."));

            return;
        }

        $this->release(max(self::JEDA[$this->attempts() - 1] ?? 60, min($jeda ?? 0, 300)));
    }

    private function gagal(string $sebab): void
    {
        Log::warning($sebab);
        $this->fail(new RuntimeException($sebab));
    }
}
