<?php

namespace App\Filament\Admin\Clusters;

use BackedEnum;
use Filament\Clusters\Cluster;
use Filament\Pages\Enums\SubNavigationPosition;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Domain Inventaris: menyatukan Katalog, Unit Aset, dan Stok dalam sub-tab horizontal tanpa mengubah URL resource. */
class Inventaris extends Cluster
{
    protected static ?string $title = 'Inventaris';

    protected static ?string $navigationLabel = 'Inventaris';

    protected static ?string $slug = 'inventaris';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|UnitEnum|null $navigationGroup = 'Kelola';

    protected static ?int $navigationSort = 1;

    protected static ?SubNavigationPosition $subNavigationPosition = SubNavigationPosition::Top;

    /** Pertahankan URL lama (/admin/katalog, /admin/aset, /admin/stok) agar bookmark, middleware, dan tes tidak berubah. */
    public static function prependClusterSlug(Panel $panel, string $slug): string
    {
        return $slug;
    }
}
