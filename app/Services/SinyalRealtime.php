<?php

namespace App\Services;

use App\Events\AdaKabarBaru;
use App\Support\Realtime;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Memberi tahu browser penerima bahwa ada notifikasi baru (P43). Notifikasinya sendiri sudah tersimpan di database.
 *
 * Sinyal keluar setelah transaksi tersimpan dan tidak pernah menggagalkan pemanggilnya. Setelah satu kegagalan,
 * sinyal dilewati selama JEDA_DETIK supaya tombol petugas tidak menunggu Reverb berulang kali. Selama itu
 * polling yang memperbarui halaman.
 */
class SinyalRealtime
{
    public const JEDA_DETIK = 30;

    private const KUNCI_JEDA = 'pikat:realtime:jeda';

    /** @param  iterable<int>  $idPenerima */
    public function kirim(iterable $idPenerima): void
    {
        $id = array_values(array_unique([...$idPenerima]));

        if ($id === [] || ! Realtime::aktif()) {
            return;
        }

        DB::afterCommit(fn () => $this->siarkan($id));
    }

    /** @param  list<int>  $id */
    private function siarkan(array $id): void
    {
        try {
            if (! Cache::has(self::KUNCI_JEDA)) {
                event(new AdaKabarBaru($id));
            }
        } catch (Throwable $galat) {
            rescue(fn () => $this->jeda($galat), report: false);
        }
    }

    /** Satu baris log per masa jeda, juga bila beberapa permintaan gagal bersamaan. */
    private function jeda(Throwable $galat): void
    {
        // Cache yang ikut bermasalah tidak boleh menyembunyikan catatannya.
        if (rescue(fn (): bool => Cache::add(self::KUNCI_JEDA, true, self::JEDA_DETIK), true, false)) {
            Log::warning(sprintf(
                'Sinyal real time gagal dikirim, dilewati %d detik. Halaman tetap diperbarui lewat polling. Sebab: %s',
                self::JEDA_DETIK,
                $this->tanpaRahasia($galat->getMessage()),
            ));
        }
    }

    /** Pesan galat Pusher memuat alamat API beserta id aplikasinya. */
    private function tanpaRahasia(string $pesan): string
    {
        $rahasia = array_filter(array_map(
            fn (string $kunci): string => (string) config("broadcasting.connections.reverb.{$kunci}"),
            ['app_id', 'key', 'secret'],
        ));

        return str_replace($rahasia, '***', (string) preg_replace('~\s*\(see [^)]*\)|\s+for https?://\S+~', '', $pesan));
    }
}
