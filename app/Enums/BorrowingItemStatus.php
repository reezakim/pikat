<?php

namespace App\Enums;

use BackedEnum;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum BorrowingItemStatus: string implements HasColor, HasIcon, HasLabel
{
    case Requested = 'requested';
    case Approved = 'approved';
    case Issued = 'issued';
    case ReturnReceived = 'return_received';
    case InspectionPending = 'inspection_pending';
    case Completed = 'completed';
    case FollowUp = 'follow_up';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Requested => 'Menunggu persetujuan',
            self::Approved => 'Disetujui, siap diambil',
            self::Issued => 'Sedang dipinjam',
            self::ReturnReceived => 'Diterima, belum diperiksa',
            self::InspectionPending => 'Menunggu pemeriksaan',
            self::Completed => 'Selesai',
            self::FollowUp => 'Perlu tindak lanjut',
            self::Rejected => 'Ditolak',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Requested => 'warning',
            self::Approved => 'success',
            self::Issued => 'info',
            self::ReturnReceived => 'warning',
            self::InspectionPending => 'warning',
            self::Completed => 'success',
            self::FollowUp => 'danger',
            self::Rejected => 'danger',
            self::Cancelled => 'gray',
        };
    }

    public function getIcon(): BackedEnum
    {
        return match ($this) {
            self::Requested => Heroicon::Clock,
            self::Approved => Heroicon::CheckCircle,
            self::Issued => Heroicon::ArrowUpRight,
            self::ReturnReceived => Heroicon::InboxArrowDown,
            self::InspectionPending => Heroicon::ClipboardDocumentList,
            self::Completed => Heroicon::CheckBadge,
            self::FollowUp => Heroicon::ExclamationTriangle,
            self::Rejected => Heroicon::XCircle,
            self::Cancelled => Heroicon::NoSymbol,
        };
    }

    /**
     * Status yang berarti unit sedang dialokasikan. Harus sama dengan partial unique index.
     *
     * @return array<self>
     */
    public static function activeAllocations(): array
    {
        return [self::Approved, self::Issued, self::ReturnReceived, self::InspectionPending];
    }

    /**
     * Unit sudah diterima Toolman dan belum selesai diperiksa.
     *
     * @return array<self>
     */
    public static function awaitingInspection(): array
    {
        return [self::ReturnReceived, self::InspectionPending];
    }

    /**
     * Status yang berarti siswa memegang barang ini, jadi ikut dihitung dalam batas unit per siswa.
     *
     * @return array<int, string>
     */
    public static function heldValues(): array
    {
        return [self::Requested->value, self::Approved->value, self::Issued->value];
    }
}
