<?php

namespace App\Enums;

use BackedEnum;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/** Hasil pengecekan kelengkapan satu unit. */
enum ComponentStatus: string implements HasColor, HasIcon, HasLabel
{
    case Pending = 'pending';
    case Matched = 'matched';
    case PendingVerification = 'pending_verification';
    case Damaged = 'damaged';
    case MissingConfirmed = 'missing_confirmed';
    /** Rusak, unitnya masuk perbaikan dan kasusnya di Kaprog. Bukan lagi kewajiban siswa. */
    case DamagedConfirmed = 'damaged_confirmed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Ikut dipinjam',
            self::Matched => 'Kembali lengkap',
            self::PendingVerification => 'Belum kembali, perlu dicek',
            self::Damaged => 'Rusak, perlu dicek',
            self::MissingConfirmed => 'Ditutup tanpa kelengkapan',
            self::DamagedConfirmed => 'Rusak, dilaporkan ke Kaprog',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'info',
            self::Matched => 'success',
            self::PendingVerification => 'warning',
            self::Damaged => 'danger',
            self::MissingConfirmed, self::DamagedConfirmed => 'gray',
        };
    }

    public function getIcon(): BackedEnum
    {
        return match ($this) {
            self::Pending => Heroicon::ArrowUpRight,
            self::Matched => Heroicon::CheckCircle,
            self::PendingVerification => Heroicon::Clock,
            self::Damaged, self::DamagedConfirmed => Heroicon::ExclamationTriangle,
            self::MissingConfirmed => Heroicon::NoSymbol,
        };
    }

    /**
     * Kewajiban yang belum selesai: menahan pemeriksaan unitnya dan pinjaman baru siswanya.
     *
     * @return array<self>
     */
    public static function unresolved(): array
    {
        return [self::PendingVerification, self::Damaged];
    }
}
