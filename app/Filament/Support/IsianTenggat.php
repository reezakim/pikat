<?php

namespace App\Filament\Support;

use App\Support\Waktu;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Throwable;

/**
 * Isian tenggat: tombol Sekarang, +30 menit, +1 jam, dan kalimat ringkasan.
 *
 * Tombol dihitung dari jam server dan hanya pembantu isian. Batas "setelah sekarang" tetap diperiksa di server,
 * di sini dan sekali lagi di layanan.
 */
class IsianTenggat
{
    /**
     * Dengan $dari (tambah tenggat), tombol menambah dari tenggat itu dan nilainya wajib sesudahnya. Tombol
     * Sekarang tidak ditampilkan, karena hasilnya selalu sebelum tenggat yang belum lewat.
     */
    public static function buat(string $name, string $label, ?string $catatan = null, ?CarbonInterface $dari = null): DateTimePicker
    {
        return DateTimePicker::make($name)
            ->label($label)
            ->hint('Format 24 jam, WIB')
            ->native(false)
            ->displayFormat('D, j M Y H.i')
            ->seconds(false)
            ->closeOnDateSelection(false)
            ->live()
            ->markAsRequired()
            ->rule('required')
            // Membandingkan waktu sebenarnya. Aturan after:now membaca isian WIB sebagai UTC.
            ->rule(static fn (DateTimePicker $component): Closure => static function (string $attribute, mixed $value, Closure $fail) use ($component, $dari): void {
                $waktu = self::waktu($component);

                if ($waktu !== null && ! $waktu->isFuture()) {
                    $fail(__('peminjaman.galat_setelah_sekarang'));
                } elseif ($waktu !== null && $dari !== null && ! $waktu->gt($dari)) {
                    $fail(__('peminjaman.galat_baru_setelah_lama', ['waktu' => Waktu::tampil($dari)]));
                }
            })
            ->validationMessages(['required' => 'Isi kapan barang akan dikembalikan.'])
            ->aboveContent([
                ...($dari === null ? [self::tombol('sekarang', 'Sekarang', static fn (DateTimePicker $component): CarbonImmutable => Waktu::bulatkan())] : []),
                self::tombol('tambahSetengahJam', '+30 menit', static fn (DateTimePicker $component): CarbonImmutable => self::tambah($component, 30, $dari)),
                self::tombol('tambahSatuJam', '+1 jam', static fn (DateTimePicker $component): CarbonImmutable => self::tambah($component, 60, $dari)),
            ])
            ->helperText(static fn (DateTimePicker $component): string => trim(self::ringkasan(self::waktu($component), $dari !== null).' '.$catatan));
    }

    public static function ringkasan(?CarbonImmutable $waktu, bool $tambahan = false): string
    {
        if ($waktu === null) {
            return $tambahan ? 'Belum diisi. Tekan +30 menit atau +1 jam.' : 'Belum diisi. Tekan Sekarang, lalu tambah waktunya.';
        }

        return $waktu->isFuture()
            ? 'Dikembalikan '.Waktu::lengkap($waktu).' ('.Waktu::durasi($waktu).' dari sekarang).'
            : Waktu::lengkap($waktu).' sudah lewat. Pilih waktu setelah sekarang.';
    }

    /** @param  Closure(DateTimePicker): CarbonImmutable  $hitung */
    private static function tombol(string $name, string $label, Closure $hitung): Action
    {
        return Action::make($name)
            ->label($label)
            ->button()
            ->outlined()
            ->color('gray')
            // state() menerima Carbon dan menyimpannya di isian dalam zona tampilan.
            ->action(static fn (DateTimePicker $component) => $component->state($hitung($component)));
    }

    private static function tambah(DateTimePicker $component, int $minutes, ?CarbonInterface $dari): CarbonImmutable
    {
        return (self::waktu($component) ?? $dari?->toImmutable() ?? Waktu::bulatkan())->addMinutes($minutes);
    }

    /** Nilai isian dalam UTC, atau null bila kosong atau tidak terbaca. */
    private static function waktu(DateTimePicker $component): ?CarbonImmutable
    {
        try {
            $state = $component->getState();

            return blank($state) ? null : CarbonImmutable::parse($state, config('app.timezone'));
        } catch (Throwable) {
            return null;
        }
    }
}
