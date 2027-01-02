<?php

namespace App\Filament\Admin\Resources;

use App\Enums\BulkTarget;
use App\Filament\Admin\Actions\HapusMassal;
use App\Filament\Admin\Clusters\Pengaturan;
use App\Filament\Admin\Resources\AssetTypeResource\Pages\ManageAssetTypes;
use App\Models\AssetType;
use App\Support\Kunci;
use BackedEnum;
use Closure;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class AssetTypeResource extends Resource
{
    protected static ?string $model = AssetType::class;

    protected static ?string $slug = 'tipe';

    protected static ?string $modelLabel = 'tipe';

    protected static ?string $pluralModelLabel = 'Tipe';

    protected static ?string $cluster = Pengaturan::class;

    protected static ?string $navigationLabel = 'Tipe Aset';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = null;

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Select::make('category_id')->label('Kategori')->required()->relationship('category', 'name')->searchable()->preload()
                ->disabledOn('edit'),
            TextInput::make('name')->label('Nama')->required()->maxLength(100)
                ->rule(fn (Get $get, ?AssetType $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                    $ada = AssetType::query()->where('category_id', (int) ($record?->category_id ?? $get('category_id')))
                        ->where('name_key', Kunci::dari((string) $value))
                        ->when($record !== null, fn ($query) => $query->whereKeyNot($record->id))->exists();

                    if ($ada) {
                        $fail('Tipe ini sudah ada di kategori tersebut.');
                    }
                })
                ->helperText('Tanpa merek dan model. Nama barang di katalog ikut berubah.'),
            Toggle::make('is_technical')->label('Tipe teknis')->default(true)
                ->helperText('Unit baru tipe teknis tanpa pabrikan dan model masuk antrean Perlu verifikasi.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('category.name')->label('Kategori')->searchable(),
                TextColumn::make('catalog_items_count')->label('Barang')->counts('catalogItems'),
                IconColumn::make('is_technical')->label('Teknis')->boolean(),
            ])
            ->filters([SelectFilter::make('category_id')->label('Kategori')->relationship('category', 'name')])
            ->defaultSort('name')
            ->recordActions([EditAction::make()->label('Ubah')])
            ->toolbarActions([HapusMassal::buat(BulkTarget::AssetType)])
            ->emptyStateHeading('Belum ada tipe')
            ->emptyStateDescription('Tambahkan tipe lewat tombol di kanan atas, atau lewat impor aset.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageAssetTypes::route('/')];
    }
}
