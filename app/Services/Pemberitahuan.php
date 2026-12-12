<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Models\User;
use App\Notifications\PemberitahuanPikat;
use App\Support\Demo\RuangScope;
use Illuminate\Support\Facades\Notification;

/**
 * Mengirim notifikasi lonceng dari layanan domain. Pelaku aksi tidak pernah menerima notifikasinya sendiri,
 * dan akun yang diarsipkan tidak menerima apa pun.
 */
class Pemberitahuan
{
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
    }

    /**
     * Semua akun aktif dengan peran itu di ruang demo yang sama dengan siswanya, kecuali pelakunya (P35).
     * Di luar ruang demo, yaitu selalu di server sekolah, ruangnya null: semua petugas biasa.
     */
    public function kePeran(RoleName $peran, PemberitahuanPikat $notifikasi, ?User $pelaku = null): void
    {
        $penerima = User::query()
            // Ruangnya ditentukan di bawah. Masukan survei dari dalam ruang tetap sampai ke Admin.
            ->withoutGlobalScope(RuangScope::class)
            ->where('demo_room_id', $notifikasi->siswaTerkait()?->demo_room_id)
            ->active()
            ->whereRelation('role', 'name', $peran->value)
            ->when($pelaku, fn ($query) => $query->whereKeyNot($pelaku->getKey()))
            ->orderBy('id')
            ->get();

        Notification::send($penerima, $notifikasi);
    }
}
