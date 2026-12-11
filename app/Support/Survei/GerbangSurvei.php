<?php

namespace App\Support\Survei;

use App\Enums\RoleName;
use App\Filament\Support\MisiDemo;
use App\Models\User;

/**
 * Gerbang survei evaluasi (config pikat.survei.aktif). Dibaca saat panel dibangun: bila mati, halaman survei dan
 * Masukan tidak didaftarkan, jadi tidak ada rute, menu, atau tombolnya.
 */
final class GerbangSurvei
{
    public static function aktif(): bool
    {
        return (bool) config('pikat.survei.aktif');
    }

    /** 'siswa', 'toolman', atau 'kaprog' untuk akun yang boleh mengisi, selain itu null. Admin hanya membaca hasil. */
    public static function peranPengisi(?User $user): ?string
    {
        if ($user === null || ! $user->is_active) {
            return null;
        }

        return match ($user->role?->name) {
            RoleName::Student => 'siswa',
            RoleName::Toolman => 'toolman',
            RoleName::Kaprog => 'kaprog',
            default => null,
        };
    }

    /** Sumber respons dari dalam aplikasi: "demo" bila fitur demo menyala (MisiDemo::aktif). Respons Tally diimpor dengan sumber "tally". */
    public static function sumber(): string
    {
        return MisiDemo::aktif() ? 'demo' : 'sekolah';
    }
}
