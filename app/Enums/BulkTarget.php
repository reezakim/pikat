<?php

namespace App\Enums;

use App\Models\Asset;
use App\Models\AssetType;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\StockBalance;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Data yang bisa dihapus massal. Nilainya nama tabel. */
enum BulkTarget: string
{
    case Manufacturer = 'manufacturers';
    case Location = 'locations';
    case Category = 'categories';
    case AssetType = 'asset_types';
    case CatalogItem = 'catalog_items';
    case Asset = 'assets';
    case Stock = 'stock_balances';
    case User = 'users';

    /** @return class-string<Model> */
    public function model(): string
    {
        return match ($this) {
            self::Manufacturer => Manufacturer::class,
            self::Location => Location::class,
            self::Category => Category::class,
            self::AssetType => AssetType::class,
            self::CatalogItem => CatalogItem::class,
            self::Asset => Asset::class,
            self::Stock => StockBalance::class,
            self::User => User::class,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Manufacturer => 'pabrikan',
            self::Location => 'lokasi',
            self::Category => 'kategori',
            self::AssetType => 'tipe',
            self::CatalogItem => 'jenis katalog',
            self::Asset => 'aset',
            self::Stock => 'jenis stok',
            self::User => 'akun',
        };
    }
}
