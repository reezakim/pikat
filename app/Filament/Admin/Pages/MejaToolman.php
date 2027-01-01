<?php

namespace App\Filament\Admin\Pages;

use App\Enums\BorrowingItemStatus;
use App\Enums\BorrowingStatus;
use App\Enums\ExtensionStatus;
use App\Enums\FollowUpStatus;
use App\Filament\Admin\Widgets\AntreanDipinjam;
use App\Filament\Admin\Widgets\AntreanPemeriksaan;
use App\Filament\Admin\Widgets\AntreanPersetujuan;
use App\Filament\Admin\Widgets\AntreanRusak;
use App\Filament\Admin\Widgets\AntreanSanksi;
use App\Filament\Admin\Widgets\AntreanSiapDiambil;
use App\Filament\Admin\Widgets\AntreanStokMenipis;
use App\Filament\Admin\Widgets\AntreanTambahWaktu;
use App\Filament\Admin\Widgets\AntreanVerifikasi;
use App\Filament\Support\TurDemo;
use App\Models\Borrowing;
use App\Models\DueExtension;
use App\Models\FollowUp;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use UnitEnum;

class MejaToolman extends Page
{
    protected static ?string $title = 'Meja Toolman';

    protected static ?string $navigationLabel = 'Meja Kerja';

    protected static ?string $slug = 'meja';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static string|UnitEnum|null $navigationGroup = 'Operasional';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.admin.meja-toolman';

    /** Penanda tur demo (App\Filament\Support\TurDemo). Kosong di luar demo. */
    public static function getNavigationItems(): array
    {
        return TurDemo::tandaiNavigasi(parent::getNavigationItems(), 'nav-meja');
    }

    public ?string $cari = '';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isOperator();
    }

    /** Jumlah antrean aktif yang menunggu tindakan Toolman (1 kueri agregat, patuh RuangScope). */
    public static function getNavigationBadge(): ?string
    {
        if (! static::canAccess()) {
            return null;
        }

        $menungguInspeksi = array_map(
            static fn (BorrowingItemStatus $status): string => $status->value,
            BorrowingItemStatus::awaitingInspection(),
        );

        $pinjam = Borrowing::query()
            ->where(fn (Builder $query) => $query
                ->whereIn('status', [BorrowingStatus::PendingApproval, BorrowingStatus::Approved])
                ->orWhereHas('items', fn (Builder $items) => $items->whereIn('item_status', $menungguInspeksi)))
            ->selectRaw('count(*)');

        $tambah = DueExtension::query()
            ->where('status', ExtensionStatus::Pending)
            ->selectRaw('count(*)');

        $rusak = FollowUp::query()
            ->where('status', FollowUpStatus::Open)
            ->selectRaw('count(*)');

        $baris = DB::query()
            ->selectSub($pinjam, 'pinjam')
            ->selectSub($tambah, 'tambah')
            ->selectSub($rusak, 'rusak')
            ->first();

        $total = (int) ($baris->pinjam ?? 0) + (int) ($baris->tambah ?? 0) + (int) ($baris->rusak ?? 0);

        return $total > 0 ? (string) $total : null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'primary';
    }

    /** @return array<int, class-string> */
    protected function antrean(): array
    {
        return [AntreanPersetujuan::class, AntreanTambahWaktu::class, AntreanSiapDiambil::class, AntreanDipinjam::class, AntreanPemeriksaan::class, AntreanRusak::class, AntreanSanksi::class];
    }

    /**
     * Pekerjaan sela: tidak ada orang yang berdiri menunggu.
     *
     * @return array<int, class-string>
     */
    protected function sela(): array
    {
        return [AntreanStokMenipis::class, AntreanVerifikasi::class];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return ['antrean' => $this->antrean(), 'sela' => $this->sela()];
    }
}
