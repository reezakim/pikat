<?php

namespace App\Enums;

use BackedEnum;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum FollowUpStatus: string implements HasColor, HasIcon, HasLabel
{
    case Open = 'open';
    case Forwarded = 'forwarded';
    case Notified = 'notified';
    case Resolved = 'resolved';
    case WrittenOff = 'written_off';

    public function getLabel(): string
    {
        return match ($this) {
            self::Open => 'Belum diteruskan',
            self::Forwarded => 'Menunggu Kaprog',
            self::Notified => 'Peminjam sudah dikirimi pesan',
            self::Resolved => 'Sudah diperbaiki',
            self::WrittenOff => 'Ditutup tanpa perbaikan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Open, self::Forwarded => 'warning',
            self::Notified => 'info',
            self::Resolved => 'success',
            self::WrittenOff => 'gray',
        };
    }

    public function getIcon(): BackedEnum
    {
        return match ($this) {
            self::Open => Heroicon::ExclamationTriangle,
            self::Forwarded => Heroicon::Clock,
            self::Notified => Heroicon::Envelope,
            self::Resolved => Heroicon::CheckCircle,
            self::WrittenOff => Heroicon::NoSymbol,
        };
    }

    /**
     * Sedang ditangani Kaprog.
     *
     * @return array<int, self>
     */
    public static function withKaprog(): array
    {
        return [self::Forwarded, self::Notified];
    }

    /**
     * Belum selesai.
     *
     * @return array<int, self>
     */
    public static function unresolved(): array
    {
        return [self::Open, ...self::withKaprog()];
    }
}
