<?php

namespace App\Filament\Admin\Resources;

use App\Enums\BulkTarget;
use App\Filament\Admin\Actions\HapusMassal;
use App\Filament\Admin\Actions\IzinSiswaMassal;
use App\Filament\Admin\Filters\KindFilters;
use App\Filament\Admin\Resources\CatalogItemResource\Pages\KelolaFoto;
use App\Filament\Admin\Resources\CatalogItemResource\Pages\ManageCatalogItems;
use App\Filament\Support\FotoBarang;
use App\Filament\Support\Jalankan;
use App\Models\AssetType;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Manufacturer;
use App\Services\StockService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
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
        return parent::getEloquentQuery()->with(['coverPhoto', 'stockBalance', 'category', 'type', 'manufacturer'])->withAvailableCount()->withCount('assets');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            // Hanya barang habis pakai yang namanya diketik. Jenis lain dibentuk dari tipe, model, dan pabrikan.
            TextInput::make('name')->label('Nama barang')->required()->maxLength(255)
                ->visible(fn (?CatalogItem $record): bool => $record !== null && $record->type_id === null)
                ->disabled(fn (?CatalogItem $record): bool => ! $record?->is_consumable)
                ->helperText(fn (?CatalogItem $record): ?string => $record?->is_consumable ? null : 'Jenis lama. Pilih tipe supaya namanya dibentuk otomatis.'),
            Select::make('category_id')->label('Kategori')->required()->relationship('category', 'name')->searchable()->preload()
                ->live()
                ->afterStateUpdated(function (Get $get, Set $set): void {
                    $cocok = AssetType::query()->whereKey((int) $get('type_id'))->where('category_id', (int) $get('category_id'))->exists();

                    if (! $cocok) {
                        $set('type_id', null);
                    }
                }),
            Select::make('type_id')->label('Tipe')->searchable()->live()
                ->hidden(fn (?CatalogItem $record): bool => (bool) $record?->is_consumable)
                ->required(fn (?CatalogItem $record): bool => $record === null || $record->type_id !== null)
                ->disabled(fn (Get $get): bool => blank($get('category_id')))
                ->options(fn (Get $get): array => AssetType::query()->where('category_id', (int) $get('category_id'))->orderBy('name')->pluck('name', 'id')->all())
                ->createOptionForm([TextInput::make('name')->label('Nama tipe')->required()->maxLength(100)->helperText('Misal Access Point. Tanpa merek dan model.')])
                ->createOptionUsing(function (array $data, Get $get): int {
                    Gate::authorize('create', AssetType::class);

                    return AssetType::resolve(Category::query()->findOrFail((int) $get('category_id'))->id, $data['name'])->id;
                })
                ->validationMessages(['required' => 'Pilih tipe, atau buat baru lewat tanda tambah.']),
            Select::make('manufacturer_id')->label('Pabrikan')->relationship('manufacturer', 'name')->searchable()->preload()->live()
                ->createOptionForm([ManufacturerResource::isianNama()])
                ->createOptionUsing(function (array $data): int {
                    Gate::authorize('create', Manufacturer::class);

                    return Manufacturer::resolve($data['name'])->id;
                })
                ->helperText('Hanya merek. Kosongkan bila tidak diketahui.'),
            TextInput::make('model')->label('Model')->maxLength(255)->live(onBlur: true)
                ->hidden(fn (?CatalogItem $record): bool => (bool) $record?->is_consumable)
                ->helperText(fn (Get $get): string => blank($get('manufacturer_id')) && blank($get('model'))
                    && (AssetType::query()->find((int) $get('type_id'))->is_technical ?? true)
                        ? 'Peringatan: pabrikan dan model kosong. Unit baru jenis ini masuk antrean Perlu verifikasi dan tidak tampil ke siswa.'
                        : 'Boleh kosong.'),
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
            TextInput::make('kelompok_siswa')->label('Kelompok di katalog siswa')->maxLength(100)
                ->hidden(fn (?CatalogItem $record): bool => (bool) $record?->is_consumable)
                ->datalist(fn (): array => CatalogItem::query()->whereNotNull('kelompok_siswa')->distinct()->orderBy('kelompok_siswa')->pluck('kelompok_siswa')->all())
                ->helperText('Jenis dengan kelompok yang sama tampil sebagai satu kartu, dan Toolman boleh memberi unit dari jenis mana pun di dalamnya. Kosongkan untuk kartu sendiri.'),
            TextInput::make('max_per_request')->label(fn (?CatalogItem $record): string => $record?->is_consumable ? 'Maksimal per permintaan' : 'Maksimal unit per siswa')
                ->numeric()->integer()->minValue(1)->maxValue(CatalogItem::MAX_PER_REQUEST)
                ->suffix(fn (?CatalogItem $record): ?string => $record?->is_consumable ? $record->stockBalance?->unit : 'unit')
                ->helperText(fn (?CatalogItem $record): string => $record?->is_consumable
                    ? 'Kosongkan bila tanpa batas.'
                    : 'Dihitung dari semua pinjaman siswa itu yang belum kembali. Dalam satu kelompok, angka terkecil yang terisi yang berlaku. Bila semuanya kosong: '.config('pikat.maks_unit_per_jenis').'.'),
            TextInput::make('low_stock_threshold')->label('Ambang stok menipis')
                ->visible(fn (?CatalogItem $record): bool => (bool) $record?->is_consumable)
                ->numeric()->integer()->minValue(0)->maxValue(StockService::MAX)
                ->suffix(fn (?CatalogItem $record): ?string => $record?->stockBalance?->unit)
                ->helperText('Muncul di Meja Toolman bila saldo sama dengan atau di bawah angka ini. Kosongkan bila tidak perlu.'),
            Toggle::make('is_borrowable')->label(fn (?CatalogItem $record): string => $record?->is_consumable ? 'Boleh diminta siswa' : 'Boleh dipinjam siswa')->default(false),
            Toggle::make('is_active')->label('Aktif')->default(true)->helperText('Matikan untuk mengarsipkan.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->columns([
                ImageColumn::make('foto')->label('Foto')->square()->imageSize(48)
                    ->state(fn (CatalogItem $record): string => FotoBarang::url($record->coverPhoto)),
                TextColumn::make('name')->label('Nama')->sortable()
                    ->searchable(query: fn (Builder $query, string $search) => $query->matching($search))
                    ->description(fn (CatalogItem $record) => $record->specification)->wrap(),
                TextColumn::make('category.name')->label('Kategori'),
                // Ketiganya sudah ada di kolom Nama.
                TextColumn::make('type.name')->label('Tipe')->placeholder('Belum bertipe')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('manufacturer.name')->label('Pabrikan')->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('model')->label('Model')->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('available_count')->label('Tersedia')
                    ->formatStateUsing(fn (CatalogItem $record) => $record->is_consumable
                        ? ($record->stockBalance?->label() ?? 'Belum ada stok')
                        : "{$record->available_count} dari {$record->assets_count} unit"),
                IconColumn::make('is_borrowable')->label('Boleh siswa')->boolean(),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->filters([
                KindFilters::katalog(),
                TernaryFilter::make('is_borrowable')->label('Boleh siswa'),
                TernaryFilter::make('is_active')->label('Aktif'),
            ])
            ->groups([
                Group::make('type_id')->label('Tipe')->titlePrefixedWithLabel(false)
                    ->getKeyFromRecordUsing(fn (CatalogItem $record): string => (string) ($record->type_id ?? 0))
                    ->getTitleFromRecordUsing(fn (CatalogItem $record): string => $record->type->name ?? 'Belum bertipe')
                    ->orderQueryUsing(fn (Builder $query, string $direction): Builder => $query->orderByType($direction)),
            ])
            ->defaultGroup('type_id')
            ->defaultSort('name')
            ->recordActions([
                Action::make('foto')->label('Foto')->icon(Heroicon::OutlinedPhoto)
                    ->visible(fn (CatalogItem $record): bool => auth()->user()->can('update', $record))
                    ->url(fn (CatalogItem $record): string => self::getUrl('foto', ['record' => $record])),
                EditAction::make()->label('Ubah')
                    ->using(fn (EditAction $action, CatalogItem $record, array $data): CatalogItem => Jalankan::coba($action, fn () => tap($record)->update($data))),
            ])
            ->toolbarActions([IzinSiswaMassal::buka(), IzinSiswaMassal::tutup(), HapusMassal::buat(BulkTarget::CatalogItem)])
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
