<?php

namespace App\Enums;

use BackedEnum;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum OperationalStatus: string implements HasColor, HasIcon, HasLabel
{
    case Ready = 'ready';
    case Borrowed = 'borrowed';
    case PendingInspection = 'pending_inspection';
    case Charging = 'charging';
    case Maintenance = 'maintenance';
    case Unusable = 'unusable';
    case PermanentPlacement = 'permanent_placement';

    public function getLabel(): string
    {
        return match ($this) {
            self::Ready => 'Tersedia',
            self::Borrowed => 'Sedang dipinjam',
            self::PendingInspection => 'Menunggu pemeriksaan',
            self::Charging => 'Sedang diisi daya',
            self::Maintenance => 'Dalam perbaikan',
            self::Unusable => 'Tidak dapat dipakai',
            self::PermanentPlacement => 'Terpasang tetap, tidak dipinjamkan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Ready => 'success',
            self::Borrowed => 'info',
            self::PendingInspection => 'warning',
            self::Charging => 'gray',
            self::Maintenance => 'gray',
            self::Unusable => 'danger',
            self::PermanentPlacement => 'gray',
        };
    }

    public function getIcon(): BackedEnum
    {
        return match ($this) {
            self::Ready => Heroicon::CheckCircle,
            self::Borrowed => Heroicon::ArrowUpRight,
            self::PendingInspection => Heroicon::ClipboardDocumentList,
            self::Charging => Heroicon::Battery50,
            self::Maintenance => Heroicon::Wrench,
            self::Unusable => Heroicon::NoSymbol,
            self::PermanentPlacement => Heroicon::MapPin,
        };
    }

    /** Status yang hanya boleh diubah oleh alur peminjaman, bukan lewat formulir aset. */
    public function isWorkflowManaged(): bool
    {
        return in_array($this, [self::Borrowed, self::PendingInspection], true);
    }
}
