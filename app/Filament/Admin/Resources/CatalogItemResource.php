<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\CatalogItemResource\Pages\KelolaFoto;
use App\Filament\Admin\Resources\CatalogItemResource\Pages\ManageCatalogItems;
use App\Filament\Support\FotoBarang;
use App\Models\CatalogItem;
use App\Services\StockService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class CatalogItemResource extends Resource
{
    protected static ?string $model = CatalogItem::class;

    protected static ?string $slug = 'katalog';

    protected static ?string $modelLabel = 'barang';

    protected static ?string $pluralModelLabel = 'Katalog';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = 'Data';

    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['coverPhoto', 'stockBalance'])->withAvailableCount()->withCount('assets');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('name')->label('Nama barang')->required()->maxLength(255),
            Select::make('category_id')->label('Kategori')->required()->relationship('category', 'name')->searchable()->preload(),
            Select::make('manufacturer_id')->label('Pabrikan')->relationship('manufacturer', 'name')->searchable()->preload()
                ->helperText('Kosongkan bila tidak diketahui.'),
            Textarea::make('specification')->label('Spesifikasi')->rows(2),
            // Teks, bukan pemilih waktu, supaya selalu 24 jam dan tidak ikut digeser zona waktu.
            TextInput::make('borrow_cutoff_time')->label('Batas jam pinjam (WIB)')
                ->hidden(fn (?CatalogItem $record): bool => (bool) $record?->is_consumable)
                ->placeholder('13:00')->mask('99:99')
                ->rule('date_format:H:i')
                ->validationMessages(['date_format' => 'Tulis jam 00:00 sampai 23:59, misal 13:00.'])
                ->formatStateUsing(fn (?string $state): ?string => filled($state) ? substr($state, 0, 5) : null)
                ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? $state : null)
                ->helperText('Kosongkan bila tanpa batas. Lewat jam ini siswa tetap bisa mengajukan, Toolman yang memutuskan.'),
            TextInput::make('max_per_request')->label('Maksimal per permintaan')
                ->visible(fn (?CatalogItem $record): bool => (bool) $record?->is_consumable)
                ->numeric()->integer()->minValue(1)->maxValue(CatalogItem::MAX_PER_REQUEST)
                ->suffix(fn (?CatalogItem $record): ?string => $record?->stockBalance?->unit)
                ->helperText('Kosongkan bila tanpa batas.'),
            TextInput::make('low_stock_threshold')->label('Ambang stok menipis')
                ->visible(fn (?CatalogItem $record): bool => (bool) $record?->is_consumable)
                ->numeric()->integer()->minValue(0)->maxValue(StockService::MAX)
                ->suffix(fn (?CatalogItem $record): ?string => $record?->stockBalance?->unit)
                ->helperText('Muncul di Meja Toolman bila saldo sama dengan atau di bawah angka ini. Kosongkan bila tidak perlu.'),
            Toggle::make('is_borrowable')->label(fn (?CatalogItem $record): string => $record?->is_consumable ? 'Boleh diminta siswa' : 'Boleh dipinjam siswa')->default(true),
            Toggle::make('is_active')->label('Aktif')->default(true)->helperText('Matikan untuk mengarsipkan.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('foto')->label('Foto')->square()->imageSize(48)
                    ->state(fn (CatalogItem $record): string => FotoBarang::url($record->coverPhoto)),
                TextColumn::make('name')->label('Nama')->searchable()->sortable()
                    ->description(fn (CatalogItem $record) => $record->specification)->wrap(),
                TextColumn::make('category.name')->label('Kategori'),
                TextColumn::make('manufacturer.name')->label('Pabrikan')->placeholder('-')->searchable(),
                TextColumn::make('available_count')->label('Tersedia')
                    ->formatStateUsing(fn (CatalogItem $record) => $record->is_consumable
                        ? ($record->stockBalance?->label() ?? 'Belum ada stok')
                        : "{$record->available_count} dari {$record->assets_count} unit"),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->filters([
                SelectFilter::make('category_id')->label('Kategori')->relationship('category', 'name'),
                TernaryFilter::make('is_active')->label('Aktif'),
            ])
            ->defaultSort('name')
            ->recordActions([
                Action::make('foto')->label('Foto')->icon(Heroicon::OutlinedPhoto)
                    ->visible(fn (CatalogItem $record): bool => auth()->user()->can('update', $record))
                    ->url(fn (CatalogItem $record): string => self::getUrl('foto', ['record' => $record])),
                EditAction::make()->label('Ubah'),
            ])
            ->emptyStateHeading('Katalog masih kosong')
            ->emptyStateDescription('Tambahkan jenis barang lewat tombol di kanan atas.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCatalogItems::route('/'),
            'foto' => KelolaFoto::route('/{record}/foto'),
        ];
    }
}
