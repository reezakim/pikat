<?php

namespace App\Filament\Admin\Resources;

use App\Enums\BulkTarget;
use App\Filament\Admin\Actions\HapusMassal;
use App\Filament\Admin\Clusters\Pengaturan;
use App\Filament\Admin\Resources\CategoryResource\Pages\ManageCategories;
use App\Models\Category;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

class CategoryResource extends Resource
{
    protected static ?string $model = Category::class;

    protected static ?string $slug = 'kategori';

    protected static ?string $modelLabel = 'kategori';

    protected static ?string $pluralModelLabel = 'Kategori';

    protected static ?string $cluster = Pengaturan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = null;

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('name')->label('Nama')->required()->maxLength(255),
            TextInput::make('code')->label('Kode nomor inventaris')->maxLength(10)
                ->regex('/^[A-Z0-9]+$/')->unique(ignoreRecord: true)
                ->validationMessages(['regex' => 'Hanya huruf besar dan angka.', 'unique' => 'Kode ini sudah dipakai kategori lain.'])
                ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? $state : null)
                ->helperText('Misal CMP untuk PIKAT-CMP-001. Kosong = ditentukan saat impor aset.'),
            Select::make('parent_id')->label('Induk')
                ->relationship('parent', 'name', fn ($query, ?Category $record) => $query->when($record, fn ($query) => $query->whereKeyNot($record->id)))
                ->searchable()->preload(),
            Textarea::make('description')->label('Keterangan')->rows(2),
            Toggle::make('is_active')->label('Aktif')->default(true)->helperText('Matikan untuk mengarsipkan.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('code')->label('Kode')->placeholder('-'),
                TextColumn::make('parent.name')->label('Induk')->placeholder('-'),
                TextColumn::make('catalog_items_count')->label('Barang')->counts('catalogItems'),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->filters([TernaryFilter::make('is_active')->label('Aktif')])
            ->defaultSort('name')
            ->recordActions([EditAction::make()->label('Ubah')])
            ->toolbarActions([HapusMassal::buat(BulkTarget::Category)])
            ->emptyStateHeading('Belum ada kategori')
            ->emptyStateDescription('Tambahkan kategori lewat tombol di kanan atas.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageCategories::route('/')];
    }
}
