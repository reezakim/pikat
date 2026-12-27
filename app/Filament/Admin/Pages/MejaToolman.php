<?php

namespace App\Filament\Admin\Pages;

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
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class MejaToolman extends Page
{
    protected static ?string $title = 'Meja Toolman';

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
