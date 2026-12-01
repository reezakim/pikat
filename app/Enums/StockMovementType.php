<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum StockMovementType: string implements HasLabel
{
    case Initial = 'initial';
    case Add = 'add';
    case Handover = 'handover';
    case Correction = 'correction';

    public function getLabel(): string
    {
        return match ($this) {
            self::Initial => 'Stok awal',
            self::Add => 'Tambah stok',
            self::Handover => 'Diserahkan',
            self::Correction => 'Koreksi',
        };
    }
}
