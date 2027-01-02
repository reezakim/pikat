<?php

namespace App\Filament\Admin\Pages;

use App\Enums\RoleName;
use App\Filament\Admin\Widgets\GrafikBarangTeratas;
use App\Filament\Admin\Widgets\GrafikKondisiAset;
use App\Filament\Admin\Widgets\GrafikMasalah;
use App\Filament\Admin\Widgets\GrafikPeminjaman;
use App\Filament\Admin\Widgets\GrafikStatusAset;
use App\Filament\Admin\Widgets\RingkasanAset;
use App\Filament\Support\TurDemo;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/** Halaman hanya-baca untuk Kaprog. */
class Ringkasan extends Page
{
    protected static ?string $title = 'Ringkasan';

    protected static ?string $slug = 'ringkasan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBarSquare;

    protected static ?int $navigationSort = 0;

    protected string $view = 'filament.admin.ringkasan';

    /** Penanda tur demo (App\Filament\Support\TurDemo). Kosong di luar demo. */
    public static function getNavigationItems(): array
    {
        return TurDemo::tandaiNavigasi(parent::getNavigationItems(), 'nav-ringkasan');
    }

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasRole(RoleName::Kaprog, RoleName::Admin);
    }

    /** Untuk Admin masuk grup Laporan agar Meja Kerja tetap halaman pertama; untuk Kaprog tanpa grup agar langsung jadi beranda. */
    public static function getNavigationGroup(): ?string
    {
        return auth()->user()?->hasRole(RoleName::Admin) ? 'Laporan' : null;
    }

    public static function getNavigationSort(): ?int
    {
        return auth()->user()?->hasRole(RoleName::Admin) ? 1 : 0;
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Keadaan aset TKJ saat ini, dihitung langsung dari data.';
    }

    protected function getHeaderWidgets(): array
    {
        return [RingkasanAset::class];
    }

    /** Satu kolom di ponsel, dua kolom di layar lebar (bawaan halaman Filament). */
    protected function getFooterWidgets(): array
    {
        return [
            GrafikStatusAset::class,
            GrafikKondisiAset::class,
            GrafikPeminjaman::class,
            GrafikBarangTeratas::class,
            GrafikMasalah::class,
        ];
    }
}
