<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Dugaan penyebab kerusakan menurut Toolman. Hanya untuk petugas, tidak pernah ditampilkan ke siswa. */
enum DamageCause: string implements HasLabel
{
    case Usage = 'usage';
    case WornOut = 'worn_out';
    case Unclear = 'unclear';

    public function getLabel(): string
    {
        return match ($this) {
            self::Usage => 'Karena cara pemakaian',
            self::WornOut => 'Aus atau rusak sendiri',
            self::Unclear => 'Belum jelas',
        };
    }
}
