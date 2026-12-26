<?php

namespace App\Services;

use App\Jobs\KirimPush;
use App\Models\PushSubscription;
use App\Notifications\PemberitahuanPikat;
use App\Support\Demo\RuangScope;
use App\Support\IsiPush;
use App\Support\Push;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Menitipkan notifikasi HP ke antrean (P48). Notifikasi loncengnya sendiri sudah tersimpan di database.
 *
 * Seperti SinyalRealtime: berjalan setelah transaksi tersimpan dan tidak pernah menggagalkan pemanggilnya. Layanan push
 * hanya dipanggil container worker, jadi tombol petugas tidak pernah menunggunya.
 */
class PengirimPush
{
    /**
     * @param  iterable<int>  $idPenerima  sama persis dengan penerima lonceng
     * @param  bool  $gabung  kabar sejenis saling menggantikan di HP (kabar petugas)
     */
    public function kirim(iterable $idPenerima, PemberitahuanPikat $notifikasi, bool $gabung): void
    {
        $id = array_values(array_unique([...$idPenerima]));

        if ($id === [] || ! Push::aktif()) {
            return;
        }

        DB::afterCommit(fn () => $this->antrekan($id, fn (): IsiPush => IsiPush::dari($notifikasi, $gabung)));
    }

    /** Tombol "Kirim percobaan": jalur yang sama dengan notifikasi biasa. */
    public function percobaan(PushSubscription $langganan): void
    {
        app(Dispatcher::class)->dispatch(new KirimPush($langganan->getKey(), $langganan->user_id, IsiPush::percobaan()));
    }

    /**
     * @param  list<int>  $id
     * @param  callable(): IsiPush  $isi
     */
    private function antrekan(array $id, callable $isi): void
    {
        try {
            $langganan = PushSubscription::query()->whereIntegerInRaw('user_id', $id)
                // Sama dengan Push::berhak(). Diperiksa sekali lagi saat pekerjaannya berjalan.
                ->whereHas('user', fn (Builder $query) => $query->withoutGlobalScope(RuangScope::class)
                    ->whereNull(['archived_at', 'demo_room_id'])->where('must_change_password', false))
                ->orderBy('id')->get(['id', 'user_id']);

            if ($langganan->isEmpty()) {
                return;
            }

            $isi = $isi();

            // Satu pekerjaan per perangkat: yang gagal dicoba lagi sendiri, tanpa mengirim ulang ke perangkat lain.
            foreach ($langganan as $satu) {
                app(Dispatcher::class)->dispatch(new KirimPush($satu->id, $satu->user_id, $isi));
            }
        } catch (Throwable $galat) {
            // Tanpa pesan galatnya: pesan galat database memuat isi baris yang gagal disimpan.
            rescue(fn () => Log::warning('Notifikasi HP gagal dititipkan ke antrean. Loncengnya tetap tersimpan. Sebab: '.class_basename($galat)), report: false);
        }
    }

    /** Pekerjaan basi menumpuk hanya bila container worker mati. Dipanggil penjadwal. */
    public static function buangBasi(): int
    {
        $jumlah = DB::table('jobs')->where('queue', KirimPush::ANTREAN)
            ->where('created_at', '<', now()->subHour()->getTimestamp())->delete();

        if ($jumlah > 0) {
            Log::warning("{$jumlah} notifikasi HP dibuang karena menunggu lebih dari 1 jam. Periksa container worker: docker compose ps worker");
        }

        return $jumlah;
    }
}
