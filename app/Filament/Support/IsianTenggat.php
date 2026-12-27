<?php

namespace App\Filament\Support;

use App\Support\Waktu;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Throwable;

/**
 * Isian tenggat dengan pengatur jam. Pengaturnya hanya pembantu isian: batas "setelah sekarang" diperiksa di server,
 * di sini dan sekali lagi di layanan.
 */
class IsianTenggat
{
    /** Lama pinjam yang biasa dipakai di lab, dalam menit. */
    public const LAMA = [60 => '1 jam', 120 => '2 jam', 180 => '3 jam'];

    public const TAMBAHAN = [30 => '+30 menit', 60 => '+1 jam', 120 => '+2 jam'];

    /** Dengan $dari (tambah tenggat), pilihannya dihitung dari tenggat itu dan nilainya wajib sesudahnya. */
    public static function buat(string $name, string $label, ?string $catatan = null, ?CarbonInterface $dari = null): PilihJam
    {
        return PilihJam::make($name)
            ->label($label)
            ->lama($dari === null ? self::LAMA : self::TAMBAHAN)
            ->dari($dari)
            ->native(false)
            ->seconds(false)
            ->markAsRequired()
            ->rule('required')
            // Membandingkan waktu sebenarnya. Aturan after:now membaca isian WIB sebagai UTC.
            ->rule(static fn (PilihJam $component): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($component, $dari): void {
                $waktu = self::waktu($component);

                if ($waktu !== null && ! $waktu->isFuture()) {
                    $fail(__('peminjaman.galat_setelah_sekarang'));
                } elseif ($waktu !== null && $dari !== null && ! $waktu->gt($dari)) {
                    $fail(__('peminjaman.galat_baru_setelah_lama', ['waktu' => Waktu::tampil($dari)]));
                }
            })
            ->validationMessages(['required' => 'Isi kapan barang akan dikembalikan.'])
            ->helperText($catatan);
    }

    /** Nilai isian dalam UTC, atau null bila kosong atau tidak terbaca. */
    private static function waktu(PilihJam $component): ?CarbonImmutable
    {
        try {
            $state = $component->getState();

            return blank($state) ? null : CarbonImmutable::parse($state, config('app.timezone'));
        } catch (Throwable) {
            return null;
        }
    }
}
