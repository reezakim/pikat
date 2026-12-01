<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Quantity saat ini hanya untuk barang habis pakai. */
enum TrackingMode: string implements HasLabel
{
    case Individual = 'individual';
    case Quantity = 'quantity';

    public function getLabel(): string
    {
        return match ($this) {
            self::Individual => 'Per unit',
            self::Quantity => 'Per jumlah',
        };
    }
}
