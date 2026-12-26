<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Pejabat yang menandatangani rekap KIR dan KIA. */
enum PeranPenandaTangan: string implements HasLabel
{
    case KepalaSekolah = 'kepala_sekolah';
    case WakaSarpras = 'waka_sarpras';
    case KepalaUnitKerja = 'kepala_unit_kerja';

    public function getLabel(): string
    {
        return match ($this) {
            self::KepalaSekolah => 'Kepala sekolah',
            self::WakaSarpras => 'Waka Sarana Prasarana',
            self::KepalaUnitKerja => 'Kepala unit kerja',
        };
    }
}
