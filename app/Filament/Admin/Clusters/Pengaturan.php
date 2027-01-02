<?php

namespace App\Filament\Admin\Clusters;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Domain Pengaturan: menyatukan Kategori, Tipe Aset, Lokasi, Pabrikan, dan Pengguna dalam sub-tab horizontal. */
class Pengaturan extends Cluster
{
    protected static ?string $title = 'Pengaturan';

    protected static ?string $navigationLabel = 'Pengaturan';

    protected static ?string $slug = 'pengaturan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Kelola';

    protected static ?int $navigationSort = 2;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    /** Pertahankan URL lama (/admin/kategori, /admin/tipe, /admin/lokasi, /admin/pabrikan, /admin/pengguna). */
    public static function prependClusterSlug(Panel $panel, string $slug): string
    {
        return $slug;
    }
}
