<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Models\User;
use App\Notifications\PemberitahuanPikat;
use App\Support\Demo\RuangScope;
use Illuminate\Support\Facades\Notification;

/**
 * Mengirim notifikasi lonceng dari layanan domain. Pelaku aksi tidak pernah menerima notifikasinya sendiri,
 * dan akun yang diarsipkan tidak menerima apa pun. Bila PIKAT_REALTIME menyala, browser penerima ikut diberi sinyal.
 * Bila PIKAT_PUSH menyala, HP penerima yang mendaftar ikut dikirimi.
 */
class Pemberitahuan
{
    public function __construct(private SinyalRealtime $sinyal, private PengirimPush $push) {}

    /** @param  User|int|null  $penerima  pengguna, atau id-nya (misal user_id transaksi) */
    public function ke(User|int|null $penerima, PemberitahuanPikat $notifikasi, ?User $pelaku = null): void
    {
        if (is_int($penerima)) {
            $penerima = User::query()->find($penerima);
        }

        if ($penerima === null || $penerima->archived_at !== null || $penerima->is($pelaku)) {
            return;
        }

        $penerima->notify($notifikasi);
        $this->sinyal->kirim([$penerima->id]);
        $this->push->kirim([$penerima->id], $notifikasi, gabung: false);
    }

    /**
     * Semua akun aktif dengan peran itu di ruang demo yang sama dengan peminjamnya, kecuali pelakunya (P35).
     * Di luar ruang demo, yaitu selalu di server sekolah, ruangnya null: semua petugas biasa.
     *
     * @param  ?User  $kecuali  akun lain yang tidak perlu menerima, misal peminjam yang kasusnya sedang diteruskan
     */
    public function kePeran(RoleName $peran, PemberitahuanPikat $notifikasi, ?User $pelaku = null, ?User $kecuali = null): void
    {
        $penerima = User::query()
            // Ruangnya ditentukan di bawah. Masukan survei dari dalam ruang tetap sampai ke Admin.
            ->withoutGlobalScope(RuangScope::class)
            ->where('demo_room_id', $notifikasi->siswaTerkait()?->demo_room_id)
            ->active()
            ->whereRelation('role', 'name', $peran->value)
            ->when($pelaku, fn ($query) => $query->whereKeyNot($pelaku->getKey()))
            ->when($kecuali, fn ($query) => $query->whereKeyNot($kecuali->getKey()))
            ->orderBy('id')
            ->get();

        Notification::send($penerima, $notifikasi);
        $this->sinyal->kirim($penerima->modelKeys());
        // 30 siswa yang mengajukan bersamaan tidak menjadi 30 notifikasi di HP petugas.
        $this->push->kirim($penerima->modelKeys(), $notifikasi, gabung: true);
    }
}
