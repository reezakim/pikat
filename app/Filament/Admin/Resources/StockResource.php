<?php

namespace App\Filament\Admin\Resources;

use App\Enums\BulkTarget;
use App\Filament\Admin\Actions\HapusMassal;
use App\Filament\Admin\Actions\StockActions;
use App\Filament\Admin\Clusters\Inventaris;
use App\Filament\Admin\Resources\StockResource\Pages\ManageStock;
use App\Models\CatalogItem;
use App\Models\StockBalance;
use App\Support\PohonLokasi;
use App\Support\Ringkas;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Saldo barang habis pakai. Pergerakannya hanya bertambah, tidak ada ubah atau hapus. */
class StockResource extends Resource
{
    protected static ?string $model = StockBalance::class;

    protected static ?string $slug = 'stok';

    protected static ?string $modelLabel = 'stok';

    protected static ?string $pluralModelLabel = 'Stok';

    protected static ?string $cluster = Inventaris::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|UnitEnum|null $navigationGroup = null;

    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['catalogItem.category', 'catalogItem.manufacturer']);
    }

    public static function table(Table $table): Table
    {
        // Dipakai bersama semua baris, jadi nama lokasi tidak menambah kueri per baris.
        $pohon = new PohonLokasi;

        return $table
            ->stackedOnMobile()
            ->columns([
                TextColumn::make('catalogItem.name')->label('Barang')->searchable()->wrap()
                    ->formatStateUsing(fn (StockBalance $record): string => Ringkas::nama($record->catalogItem))
                    ->description(fn (StockBalance $record): string => collect([
                        $record->catalogItem->manufacturer?->name, $record->catalogItem->specification,
                    ])->filter()->implode(', ')),
                TextColumn::make('catalogItem.category.name')->label('Kategori'),
                TextColumn::make('quantity')->label('Saldo')->sortable()
                    ->formatStateUsing(fn (StockBalance $record): string => $record->label()),
                TextColumn::make('ambang')->label('Ambang menipis')->placeholder('-')
                    ->state(fn (StockBalance $record): ?string => $record->catalogItem->low_stock_threshold === null
                        ? null
                        : $record->label($record->catalogItem->low_stock_threshold)),
                IconColumn::make('catalogItem.is_active')->label('Aktif')->boolean(),
                TextColumn::make('lokasi')->label('Lokasi')->placeholder('-')->wrap()
                    ->state(fn (StockBalance $record): ?string => $record->location_id === null ? null : $pohon->nama($record->location_id)),
            ])
            ->filters([
                Filter::make('menipis')->label('Stok menipis')->toggle()->query(fn (Builder $query) => $query->low()),
            ])
            ->defaultSort(fn (Builder $query): Builder => $query->orderBy(
                CatalogItem::query()->select('name')->whereColumn('catalog_items.id', 'stock_balances.catalog_item_id'),
            ))
            ->recordActions([
                StockActions::tambah(),
                StockActions::koreksi(),
                ActionGroup::make([StockActions::ubahJenis(), StockActions::gabung(), StockActions::riwayat()])->label('Lainnya'),
            ])
            ->toolbarActions([HapusMassal::buat(BulkTarget::Stock)])
            ->emptyStateHeading('Belum ada stok')
            ->emptyStateDescription('Jenis bahan habis pakai dan stok awalnya muncul di sini.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageStock::route('/')];
    }
}
