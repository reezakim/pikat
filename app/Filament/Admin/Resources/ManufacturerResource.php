<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\ManufacturerResource\Pages\ManageManufacturers;
use App\Models\Manufacturer;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class ManufacturerResource extends Resource
{
    protected static ?string $model = Manufacturer::class;

    protected static ?string $slug = 'pabrikan';

    protected static ?string $modelLabel = 'pabrikan';

    protected static ?string $pluralModelLabel = 'Pabrikan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice;

    protected static string|UnitEnum|null $navigationGroup = 'Data';

    protected static ?int $navigationSort = 5;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('name')->label('Nama')->required()->unique(ignoreRecord: true)->maxLength(255),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('catalog_items_count')->label('Barang')->counts('catalogItems'),
            ])
            ->defaultSort('name')
            ->recordActions([EditAction::make()->label('Ubah')])
            ->emptyStateHeading('Belum ada pabrikan')
            ->emptyStateDescription('Pabrikan boleh kosong bila tidak diketahui.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageManufacturers::route('/')];
    }
}
