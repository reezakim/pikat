<?php

namespace App\Filament\Admin\Resources;

use App\Enums\BulkTarget;
use App\Filament\Admin\Actions\HapusMassal;
use App\Filament\Admin\Clusters\Pengaturan;
use App\Filament\Admin\Resources\LocationResource\Pages\ManageLocations;
use App\Models\Location;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

class LocationResource extends Resource
{
    protected static ?string $model = Location::class;

    protected static ?string $slug = 'lokasi';

    protected static ?string $modelLabel = 'lokasi';

    protected static ?string $pluralModelLabel = 'Lokasi';

    protected static ?string $cluster = Pengaturan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static string|UnitEnum|null $navigationGroup = null;

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('name')->label('Nama')->required()->maxLength(255),
            Select::make('parent_id')->label('Induk')
                ->relationship('parent', 'name', fn ($query, ?Location $record) => $query->when($record, fn ($query) => $query->whereKeyNot($record->id)))
                ->searchable()->preload(),
            TextInput::make('code')->label('Kode')->unique(ignoreRecord: true)->maxLength(50),
            Textarea::make('description')->label('Keterangan')->rows(2),
            Toggle::make('is_active')->label('Aktif')->default(true)->helperText('Matikan untuk mengarsipkan.'),
            Section::make('Data untuk rekap sekolah')
                ->description('Dipakai di Rekap KIR/KIA. Boleh dikosongkan.')
                ->collapsed()
                ->schema([
                    TextInput::make('nama_resmi')->label('Nama ruangan resmi')->maxLength(255)
                        ->helperText('Tertulis di RUANGAN. Kosong = memakai nama lokasi.'),
                    TextInput::make('nama_area')->label('Nama area')->maxLength(255)
                        ->helperText('Tertulis di AREA pada KIA. Isi hanya bila berbeda dari nama ruangan.'),
                    TextInput::make('luas_area')->label('Luas area')->maxLength(255)
                        ->helperText('Tertulis di LUAS AREA pada KIA, misal 8 x 9 meter.'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('parent.name')->label('Induk')->placeholder('-'),
                TextColumn::make('code')->label('Kode')->placeholder('-')->searchable(),
                TextColumn::make('assets_count')->label('Aset')->counts('assets'),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->filters([TernaryFilter::make('is_active')->label('Aktif')])
            ->defaultSort('name')
            ->recordActions([EditAction::make()->label('Ubah')])
            ->toolbarActions([HapusMassal::buat(BulkTarget::Location)])
            ->emptyStateHeading('Belum ada lokasi')
            ->emptyStateDescription('Tambahkan lokasi lewat tombol di kanan atas.');
    }

    public static function getPages(): array
    {
        return ['index' => ManageLocations::route('/')];
    }
}
