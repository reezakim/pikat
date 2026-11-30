<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Saat ini hanya Individual yang dipakai. Quantity menyusul bersama modul stok. */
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
