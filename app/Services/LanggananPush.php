<?php

namespace App\Services;

use App\Models\PushSubscription;
use App\Models\User;
use App\Support\Push;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Perangkat yang menerima notifikasi HP (P48). Pemiliknya selalu ditentukan pemanggil dari pengguna yang login, tidak pernah
 * dari browser. Selama PIKAT_PUSH mati tidak ada query sama sekali.
 */
class LanggananPush
{
    /** @param  array{endpoint: string, p256dh: string, auth: string}  $data  sudah divalidasi SimpanLanggananRequest */
    public function daftar(User $user, string $perangkat, array $data, string $namaPerangkat): void
    {
        $simpan = fn () => DB::transaction(function () use ($user, $perangkat, $data, $namaPerangkat): void {
            // Dua perangkat yang mendaftar bersamaan diproses bergantian, supaya batasnya tidak terlewati.
            User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $sidik = hash('sha256', $data['endpoint']);

            // Alamat yang sama berarti browser yang sama, juga bila cookie-nya hilang atau pemilik sebelumnya orang lain.
            PushSubscription::query()->where('endpoint_hash', $sidik)->where('perangkat', '!=', $perangkat)->delete();

            $langganan = PushSubscription::query()->firstOrNew(['perangkat' => $perangkat]);
            if ($langganan->user_id !== $user->getKey()) {
                $langganan->last_success_at = null;
            }
            $langganan->fill([...$data, 'user_id' => $user->getKey(), 'endpoint_hash' => $sidik, 'nama_perangkat' => $namaPerangkat])->save();

            $kelebihan = PushSubscription::query()->whereBelongsTo($user)->whereKeyNot($langganan->getKey())
                ->orderByRaw('COALESCE(last_success_at, created_at) DESC, id DESC')
                ->get(['id'])->skip(Push::MAKS_PERANGKAT - 1)->modelKeys();
            PushSubscription::query()->whereKey($kelebihan)->delete();
        });

        try {
            $simpan();
        } catch (UniqueConstraintViolationException) {
            // Dua tab mendaftarkan perangkat yang sama bersamaan. Barisnya sekarang sudah ada, jadi diperbarui.
            $simpan();
        }
    }

    public function milik(User $user, ?string $perangkat): ?PushSubscription
    {
        return $perangkat === null || ! Push::aktif() ? null
            : PushSubscription::query()->whereBelongsTo($user)->where('perangkat', $perangkat)->first();
    }

    /** Dimatikan pengguna, atau Keluar. */
    public function hapusPerangkat(User $user, ?string $perangkat): void
    {
        if ($perangkat !== null && Push::aktif()) {
            PushSubscription::query()->whereBelongsTo($user)->where('perangkat', $perangkat)->delete();
        }
    }

    /** Akun lain masuk di perangkat yang sama: kabar pemilik sebelumnya tidak boleh tampil lagi di sini. */
    public function gantiPemilik(User $masuk, ?string $perangkat): void
    {
        if ($perangkat !== null && Push::aktif()) {
            PushSubscription::query()->where('perangkat', $perangkat)->where('user_id', '!=', $masuk->getKey())->delete();
        }
    }

    /** Semua perangkat akun itu, kecuali yang disebut. */
    public function hapusSemua(User $user, ?string $kecuali = null): void
    {
        if (Push::aktif()) {
            PushSubscription::query()->whereBelongsTo($user)
                ->when($kecuali !== null, fn ($query) => $query->where('perangkat', '!=', $kecuali))->delete();
        }
    }
}
