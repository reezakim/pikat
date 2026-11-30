<?php

namespace App\Enums;

use BackedEnum;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

enum BorrowingStatus: string implements HasColor, HasIcon, HasLabel
{
    case PendingApproval = 'pending_approval';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Active = 'active';
    case ReturnReceived = 'return_received';
    case InspectionPending = 'inspection_pending';
    case FollowUp = 'follow_up';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::PendingApproval => 'Menunggu persetujuan',
            self::Approved => 'Disetujui, siap diambil',
            self::Rejected => 'Ditolak',
            self::Active => 'Sedang dipinjam',
            self::ReturnReceived => 'Diterima, belum diperiksa',
            self::InspectionPending => 'Menunggu pemeriksaan',
            self::FollowUp => 'Perlu tindak lanjut',
            self::Completed => 'Selesai',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::PendingApproval => 'warning',
            self::Approved => 'success',
            self::Rejected => 'danger',
            self::Active => 'info',
            self::ReturnReceived => 'warning',
            self::InspectionPending => 'warning',
            self::FollowUp => 'danger',
            self::Completed => 'success',
            self::Cancelled => 'gray',
        };
    }

    public function getIcon(): BackedEnum
    {
        return match ($this) {
            self::PendingApproval => Heroicon::Clock,
            self::Approved => Heroicon::CheckCircle,
            self::Rejected => Heroicon::XCircle,
            self::Active => Heroicon::ArrowUpRight,
            self::ReturnReceived => Heroicon::InboxArrowDown,
            self::InspectionPending => Heroicon::ClipboardDocumentList,
            self::FollowUp => Heroicon::ExclamationTriangle,
            self::Completed => Heroicon::CheckBadge,
            self::Cancelled => Heroicon::NoSymbol,
        };
    }
}
