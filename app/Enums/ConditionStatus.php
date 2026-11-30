<?php

namespace App\Enums;

use BackedEnum;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum ConditionStatus: string implements HasColor, HasIcon, HasLabel
{
    case Good = 'good';
    case Fair = 'fair';
    case Damaged = 'damaged';
    case Unknown = 'unknown';

    public function getLabel(): string
    {
        return match ($this) {
            self::Good => 'Baik',
            self::Fair => 'Kurang baik',
            self::Damaged => 'Rusak berat',
            self::Unknown => 'Belum diperiksa',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Good => 'success',
            self::Fair => 'warning',
            self::Damaged => 'danger',
            self::Unknown => 'gray',
        };
    }

    public function getIcon(): BackedEnum
    {
        return match ($this) {
            self::Good => Heroicon::CheckCircle,
            self::Fair => Heroicon::MinusCircle,
            self::Damaged => Heroicon::XCircle,
            self::Unknown => Heroicon::QuestionMarkCircle,
        };
    }

    public function isBorrowable(): bool
    {
        return in_array($this, [self::Good, self::Fair], true);
    }
}
