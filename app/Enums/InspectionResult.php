<?php

namespace App\Enums;

use BackedEnum;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum InspectionResult: string implements HasColor, HasIcon, HasLabel
{
    case Passed = 'passed';
    case Damaged = 'damaged';

    public function getLabel(): string
    {
        return match ($this) {
            self::Passed => 'Layak, kembali tersedia',
            self::Damaged => 'Rusak, perlu tindak lanjut',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Passed => 'success',
            self::Damaged => 'danger',
        };
    }

    public function getIcon(): BackedEnum
    {
        return match ($this) {
            self::Passed => Heroicon::CheckCircle,
            self::Damaged => Heroicon::ExclamationTriangle,
        };
    }
}
