<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Pinjam dikembalikan. Minta barang habis pakai, tanpa tenggat dan pengembalian. */
enum BorrowingType: string implements HasColor, HasLabel
{
    case Loan = 'loan';
    case Request = 'request';

    public function getLabel(): string
    {
        return match ($this) {
            self::Loan => 'Pinjam',
            self::Request => 'Minta',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Loan => 'info',
            self::Request => 'gray',
        };
    }
}
