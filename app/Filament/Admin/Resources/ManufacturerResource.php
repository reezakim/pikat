<?php

namespace App\Filament\Admin\Resources;

use App\Enums\BulkTarget;
use App\Filament\Admin\Actions\HapusMassal;
use App\Filament\Admin\Actions\ManufacturerActions;
use App\Filament\Admin\Clusters\Pengaturan;
use App\Filament\Admin\Resources\ManufacturerResource\Pages\ManageManufacturers;
use App\Models\Manufacturer;
use BackedEnum;
use Closure;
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

    protected static ?string $cluster = Pengaturan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice;

    protected static string|UnitEnum|null $navigationGroup = null;

    protected static ?int $navigationSort = 4;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            self::isianNama()->unique(ignoreRecord: true)
                ->rule(fn (?Manufacturer $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    $twin = Manufacturer::sameName((string) $value, $record?->id);

                    if ($twin !== null && (string) $value !== $record?->name) {
                        $fail(Manufacturer::DUPLICATE.": {$twin->name}.");
                    }
                }),
        ]);
    }

    /** Dipakai juga untuk membuat pabrikan di formulir Katalog. Di sana nama yang sudah ada langsung dipakai, bukan ditolak. */
    public static function isianNama(): TextInput
    {
        return TextInput::make('name')->label('Nama')->required()->maxLength(255)
            ->live(onBlur: true)
            ->helperText(fn (?string $state): string => Manufacturer::looksLikeModel((string) $state)
                ? 'Peringatan: tampak memuat kode model. Isi hanya merek, modelnya diisi di menu Katalog.'
                : 'Hanya merek, misal TP-Link.');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('catalog_items_count')->label('Barang')->counts('catalogItems'),
            ])
            ->defaultSort('name')
            ->recordActions([EditAction::make()->label('Ubah'), ManufacturerActions::gabungkan()])
            ->toolbarActions([HapusMassal::buat(BulkTarget::Manufacturer)])
            ->emptyStateHeading('Belum ada pabrikan')
            ->emptyStateDescription('Pabrikan boleh kosong bila tidak diketahui.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageManufacturers::route('/')];
    }
}
