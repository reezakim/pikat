<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\FollowUpStatus;
use App\Enums\OperationalStatus;
use App\Enums\RoleName;
use App\Filament\Support\Polling;
use App\Models\Asset;
use App\Models\FollowUp;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class RingkasanAset extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected function getPollingInterval(): ?string
    {
        return Polling::interval();
    }

    protected int|array|null $columns = ['default' => 2, 'xl' => 4];

    public static function canView(): bool
    {
        return (bool) auth()->user()?->hasRole(RoleName::Kaprog, RoleName::Admin);
    }

    protected function getStats(): array
    {
        return [
            Stat::make('Aset tersedia', Asset::query()->allocatable()->count())
                ->icon(Heroicon::OutlinedCheckCircle)
                ->description('Siap dipinjam dan layak'),
            Stat::make('Sedang dipinjam', $this->countStatus(OperationalStatus::Borrowed))
                ->icon(Heroicon::OutlinedArrowUpRight)
                ->description('Sudah diserahkan ke siswa'),
            Stat::make('Menunggu pemeriksaan', $this->countStatus(OperationalStatus::PendingInspection))
                ->icon(Heroicon::OutlinedClipboardDocumentList)
                ->description('Sudah diterima, belum diperiksa'),
            Stat::make('Perlu tindak lanjut', FollowUp::whereIn('status', FollowUpStatus::withKaprog())->count())
                ->icon(Heroicon::OutlinedExclamationTriangle)
                ->description('Rusak, sudah diteruskan Toolman'),
        ];
    }

    private function countStatus(OperationalStatus $status): int
    {
        return Asset::where('is_active', true)->where('operational_status', $status)->count();
    }
}
