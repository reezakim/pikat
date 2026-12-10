<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Models\User;
use App\Notifications\PemberitahuanPikat;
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

    /** Semua akun aktif dengan peran itu, kecuali pelakunya. */
    public function kePeran(RoleName $peran, PemberitahuanPikat $notifikasi, ?User $pelaku = null): void
    {
        $penerima = User::query()
            ->active()
            ->whereRelation('role', 'name', $peran->value)
            ->when($pelaku, fn ($query) => $query->whereKeyNot($pelaku->getKey()))
            ->orderBy('id')
            ->get();

        Notification::send($penerima, $notifikasi);
    }
}
