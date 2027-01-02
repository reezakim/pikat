<?php

namespace App\Filament\Admin\Resources;

use App\Enums\BorrowingItemStatus;
use App\Enums\BulkTarget;
use App\Enums\ConditionStatus;
use App\Enums\OperationalStatus;
use App\Filament\Admin\Actions\AssetActions;
use App\Filament\Admin\Actions\HapusMassal;
use App\Filament\Admin\Actions\LabelActions;
use App\Filament\Admin\Actions\PlacementActions;
use App\Filament\Admin\Clusters\Inventaris;
use App\Filament\Admin\Filters\KindFilters;
use App\Filament\Admin\Resources\AssetResource\Pages\ManageAssets;
use App\Filament\Support\FotoBarang;
use App\Filament\Support\Jalankan;
use App\Models\Asset;
use App\Models\BorrowingComponent;
use App\Models\CatalogItem;
use App\Models\Photo;
use App\Services\AssetRegistry;
use App\Services\LoanComponents;
use App\Services\PhotoManager;
use App\Support\PohonLokasi;
use App\Support\Ringkas;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Group as Kelompok;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use UnitEnum;

class AssetResource extends Resource
{
    protected static ?string $model = Asset::class;

    protected static ?string $slug = 'aset';

    protected static ?string $modelLabel = 'aset';

    protected static ?string $pluralModelLabel = 'Aset';

    protected static ?string $cluster = Inventaris::class;

    protected static ?string $navigationLabel = 'Unit Aset';

    protected static ?string $recordTitleAttribute = 'inventory_number';

    protected static bool $isGloballySearchable = true;

    protected static int $globalSearchResultsLimit = 6;

    protected static ?bool $isGlobalSearchForcedCaseInsensitive = true;

    protected static ?int $globalSearchSort = 1;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedComputerDesktop;

    protected static string|UnitEnum|null $navigationGroup = null;

    protected static ?int $navigationSort = 2;

    /** @return array<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['inventory_number', 'serial_number', 'catalogItem.name', 'catalogItem.model', 'catalogItem.type.name', 'catalogItem.manufacturer.name'];
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->select(['assets.id', 'assets.catalog_item_id', 'assets.location_id', 'assets.inventory_number', 'assets.serial_number', 'assets.operational_status', 'assets.condition_status', 'assets.is_active'])
            ->with(['catalogItem:id,name,type_id,manufacturer_id,model', 'catalogItem.type:id,name', 'catalogItem.manufacturer:id,name', 'location:id,name']);
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        /** @var Asset $record */
        return [
            'Barang' => Ringkas::nama($record->catalogItem),
            'Lokasi' => $record->location?->name ?? '-',
            'Status' => $record->operational_status->getLabel(),
        ];
    }

    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        if (! static::canView($record)) {
            return null;
        }

        /** @var Asset $record */
        return static::getUrl('index', ['tableSearch' => $record->inventory_number]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['photo', 'catalogItem.coverPhoto', 'catalogItem.category', 'catalogItem.type', 'catalogItem.manufacturer', 'location', 'activeAllocations']);
    }

    /**
     * Kelengkapan yang dilaporkan rusak ditanyakan penggantinya saat asetnya dicatat layak lagi.
     *
     * @return array<int, Radio>
     */
    private static function pengganti(?Asset $record): array
    {
        return $record === null ? [] : app(LoanComponents::class)->awaitingReplacement($record)->map(fn (BorrowingComponent $satu): Radio => Radio::make("pengganti.{$satu->id}")
            ->label("{$satu->component_name_snapshot} yang rusak, sudah ada penggantinya?")
            ->options(['1' => 'Sudah ada', '0' => 'Belum ada'])
            ->descriptions(['1' => 'Serahkan berikutnya mulai dari jumlah lengkap.', '0' => 'Serahkan berikutnya mulai dari jumlah yang masih baik.'])
            ->markAsRequired()
            ->rule('required', fn (Get $get): bool => self::layak($get('condition_status')))
            ->validationMessages(['required' => "Pilih apakah pengganti {$satu->component_name_snapshot} sudah ada."]))->all();
    }

    private static function layak(mixed $kondisi): bool
    {
        return ($kondisi instanceof ConditionStatus ? $kondisi : ConditionStatus::tryFrom((string) $kondisi))?->isBorrowable() ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        $locked = fn (?Asset $record): bool => (bool) $record?->hasActiveAllocation();

        return $schema->columns(1)->components([
            TextInput::make('inventory_number')->label('Nomor inventaris')->required()->maxLength(255)
                ->unique(ignoreRecord: true)
                ->validationMessages(['unique' => 'Nomor inventaris ini sudah dipakai aset lain.']),
            Select::make('catalog_item_id')->label('Barang')->required()
                ->relationship('catalogItem', 'name', fn (Builder $query) => $query->where('is_consumable', false))
                ->searchable()->preload()->disabled($locked)
                ->live()
                // Foto model lama tidak berlaku untuk barang lain. Foto khusus aset tetap terpilih.
                ->afterStateUpdated(fn (Set $set, ?Asset $record) => $set(
                    'pilihan_foto',
                    (string) ($record?->photo !== null && $record->photo->catalog_item_id === null ? $record->photo_id : 0),
                )),
            Select::make('location_id')->label('Lokasi')->required()->relationship('location', 'name')->searchable()->preload(),
            TextInput::make('serial_number')->label('Nomor seri')->maxLength(255)
                ->helperText('Kosongkan bila tidak diketahui. Jangan diisi dengan nomor inventaris.'),
            Select::make('condition_status')->label('Kondisi fisik')->required()->options(ConditionStatus::class)
                ->default(ConditionStatus::Unknown)->disabled($locked),
            Kelompok::make(fn (?Asset $record): array => self::pengganti($record))->hiddenOn('create')
                ->visibleJs("['good', 'fair'].includes(\$get('condition_status'))"),
            Select::make('operational_status')->label('Status')->required()
                ->options(fn (?Asset $record): array => collect(OperationalStatus::cases())
                    ->reject(fn (OperationalStatus $status) => $status->isWorkflowManaged() && $record?->operational_status !== $status)
                    ->mapWithKeys(fn (OperationalStatus $status) => [$status->value => $status->getLabel()])->all())
                ->disabled($locked)
                ->helperText(fn (?Asset $record): ?string => $locked($record) ? 'Terikat peminjaman, diubah lewat Meja Toolman.' : null),
            Toggle::make('khusus_guru')->label(Asset::MARK_TEACHER)
                ->helperText('Siswa tidak melihat dan tidak bisa meminjam unit ini. Pinjaman yang sedang berjalan tidak terpengaruh.'),
            TextInput::make('acquired_period')->label('Tahun perolehan')->maxLength(50)->helperText('Sesuai sumber, misal "2024".'),
            TextInput::make('source_reference')->label('Rujukan sumber')->maxLength(255),
            Textarea::make('notes')->label('Catatan')->rows(3),
            Radio::make('pilihan_foto')->label('Pilih dari foto model')->visibleOn('edit')
                ->options(fn (Get $get, ?Asset $record): array => self::pilihanFoto((int) $get('catalog_item_id'), $record))
                ->afterStateHydrated(fn (Radio $component, ?Asset $record) => $component->state((string) ($record?->photo_id ?? 0))),
            FotoBarang::isian('unggah_foto', 'Atau unggah foto khusus aset ini')->visibleOn('edit')
                ->helperText('Bila diisi, foto ini yang dipakai. JPG, PNG, atau WebP, maksimal 5 MB.'),
            Toggle::make('is_active')->label('Aktif')->default(true)->disabled($locked)->helperText('Matikan untuk mengarsipkan.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        // Dipakai bersama semua baris, jadi nama lengkap lokasi tidak menambah kueri per baris.
        $pohon = new PohonLokasi;

        return $table
            ->stackedOnMobile()
            ->columns([
                ViewColumn::make('inventory_number')
                    ->label('Aset')
                    ->view('filament.admin.kolom-aset-identitas')
                    ->sortable()
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $like = '%'.addcslashes($search, '%_\\').'%';

                        return $query->where(fn (Builder $q) => $q
                            ->where('assets.inventory_number', 'ilike', $like)
                            ->orWhere('assets.serial_number', 'ilike', $like)
                            ->orWhereHas('catalogItem', fn (Builder $item) => $item->matching($search)));
                    })
                    ->extraCellAttributes(['class' => 'pikat-kolom-aset']),
                TextColumn::make('lokasi')
                    ->label('Lokasi')
                    ->state(fn (Asset $record): string => $pohon->nama($record->location_id))
                    ->extraCellAttributes(['class' => 'pikat-aset-lokasi'])
                    ->tooltip(fn (Asset $record): ?string => mb_strlen($pohon->nama($record->location_id)) > 28 ? $pohon->nama($record->location_id) : null),
                TextColumn::make('condition_status')->label('Kondisi')->badge(),
                ViewColumn::make('operational_status')
                    ->label('Status')
                    ->view('filament.admin.kolom-aset-status')
                    ->sortable()
                    ->extraCellAttributes(['class' => 'pikat-kolom-status']),
                // Kelimanya sudah diringkas di kolom Aset dan Status; tetap tersedia sebagai kolom opsional.
                TextColumn::make('tipe')->label('Tipe')->wrap()->toggleable(isToggledHiddenByDefault: true)
                    ->state(fn (Asset $record): string => $record->catalogItem->type->name ?? $record->catalogItem->name),
                TextColumn::make('catalogItem.manufacturer.name')->label('Pabrikan')->placeholder('-')->wrap()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('catalogItem.model')->label('Model')->placeholder('-')->wrap()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('catalogItem.specification')->label('Spesifikasi')->placeholder('-')->limit(40)->toggleable(isToggledHiddenByDefault: true)
                    ->tooltip(fn (Asset $record): ?string => mb_strlen((string) $record->catalogItem->specification) > 40 ? $record->catalogItem->specification : null),
                TextColumn::make('bisa')->label('Bisa dipinjam')->wrap()->toggleable(isToggledHiddenByDefault: true)
                    ->state(fn (Asset $record): string => $record->allocationBlockReason() ?? 'Ya'),
                TextColumn::make('status_label')->label('Status label')->toggleable(isToggledHiddenByDefault: true)
                    ->state(fn (Asset $record): string => match (true) {
                        $record->isLabeled() && $record->isLabelQueued() => 'Sudah berlabel (antre cetak ulang)',
                        $record->isLabeled() => 'Sudah berlabel',
                        $record->isLabelQueued() => 'Antre cetak',
                        default => 'Belum berlabel',
                    }),
            ])
            ->searchPlaceholder('Nomor, seri, tipe, pabrikan, model, spesifikasi')
            ->filters([
                SelectFilter::make('location_id')->label('Lokasi')->relationship('location', 'name'),
                SelectFilter::make('condition_status')->label('Kondisi')->options(ConditionStatus::class),
                SelectFilter::make('operational_status')->label('Status')->options(OperationalStatus::class),
                SelectFilter::make('status_label')
                    ->label('Status label')
                    ->options([
                        'belum' => 'Belum berlabel',
                        'antre' => 'Antre cetak',
                        'terpasang' => 'Sudah berlabel',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'belum' => $query->whereNull('assets.labeled_at'),
                        'antre' => $query->whereNotNull('assets.label_queued_at'),
                        'terpasang' => $query->whereNotNull('assets.labeled_at'),
                        default => $query,
                    }),
                Filter::make('perlu_verifikasi')->label(Asset::MARK_VERIFY)->toggle()
                    ->query(fn (Builder $query) => $query->where('needs_verification', true)),
                KindFilters::aset(),
                KindFilters::kecuali(),
                // Dicari, supaya ratusan jenis barang tidak dimuat sebagai pilihan.
                SelectFilter::make('catalog_item_id')->label('Barang')->relationship('catalogItem', 'name')->searchable(),
                Filter::make('penempatan_tetap')->label(Asset::MARK_FIXED)->toggle()
                    ->query(fn (Builder $query) => $query->where('operational_status', OperationalStatus::PermanentPlacement)),
                TernaryFilter::make('khusus_guru')->label(Asset::MARK_TEACHER),
                TernaryFilter::make('is_active')->label('Aktif'),
            ])
            ->filtersFormColumns(4)
            ->filtersFormWidth(Width::FourExtraLarge)
            ->filtersTriggerAction(fn (Action $action): Action => $action->button()->label('Filter'))
            ->groups([
                Group::make('location_id')->label('Lokasi')
                    ->getTitleFromRecordUsing(fn (Asset $record): string => $pohon->nama($record->location_id))
                    ->orderQueryUsing(fn (Builder $query, string $direction): Builder => self::urutLokasi($query, $direction, $pohon)),
                // Dikunci per id, karena dua kategori boleh bernama sama.
                Group::make('catalogItem.category_id')->label('Kategori')
                    ->getTitleFromRecordUsing(fn (Asset $record): string => $record->catalogItem->category->name)
                    ->orderQueryUsing(fn (Builder $query, string $direction): Builder => self::urutKategori($query, $direction)),
            ])
            ->defaultSort('inventory_number')
            // Tanpa pilihan "semua": aset bisa ribuan.
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(10)
            ->recordActions([
                AssetActions::verifikasi(),
                Action::make('detail')->label('Detail')->icon(Heroicon::OutlinedEye)
                    ->visible(fn (Asset $record): bool => auth()->user()->can('view', $record))
                    ->modalHeading(fn (Asset $record): string => $record->inventory_number)
                    ->modalContent(fn (Asset $record) => view('filament.admin.detail-aset', [
                        'aset' => $record,
                        'peminjam' => $record->borrowingItems()->where('item_status', BorrowingItemStatus::Issued)->with('borrowing.user')->first()?->borrowing->user,
                        'riwayat' => $record->followUps()->with(['asset', 'resolver', 'borrowingItem.borrowing'])->get(),
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup'),
                EditAction::make()->label('Ubah')
                    ->using(function (EditAction $action, Asset $record, array $data, AssetRegistry $registry): Asset {
                        $asset = Jalankan::coba($action, fn () => $registry->update($record, $data, auth()->user()));
                        FotoBarang::buangSementara($data['unggah_foto'] ?? null);

                        return $asset;
                    })
                    ->after(fn (ManageAssets $livewire) => $livewire->hitungUlangTab()),
            ])
            ->toolbarActions([
                HapusMassal::buat(BulkTarget::Asset),
                LabelActions::masukAntrean(),
                LabelActions::cetakLabel(),
                LabelActions::tandaiTerpasang(),
                PlacementActions::bisaDipinjam(),
                PlacementActions::terpasangTetap(),
                BulkAction::make('pasangFoto')->label('Pasang foto model')->icon(Heroicon::OutlinedPhoto)
                    ->visible(fn (): bool => (bool) auth()->user()?->isOperator())
                    ->modalHeading('Pasang foto model')
                    ->modalDescription('Semua aset terpilih harus dari satu barang.')
                    ->schema(fn (Collection $records): array => [
                        Radio::make('photo_id')->label('Foto model')->required()
                            ->options(self::pilihanMassal($records))
                            ->helperText('Bila kosong, unggah dulu fotonya di menu Katalog.')
                            ->validationMessages(['required' => 'Pilih satu foto.']),
                    ])
                    ->modalSubmitActionLabel('Pasang')
                    ->deselectRecordsAfterCompletion()
                    ->action(function (BulkAction $action, Collection $records, array $data, PhotoManager $photos): void {
                        $photo = Photo::findOrFail((int) $data['photo_id']);
                        Jalankan::aksi($action, fn () => $photos->applyToAssets($records->pluck('id')->all(), $photo, auth()->user()), 'Foto dipasang');
                    }),
                BulkAction::make('lepasFoto')->label('Lepas foto aset')->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->visible(fn (): bool => (bool) auth()->user()?->isOperator())
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalDescription('Aset terpilih kembali memakai foto model.')
                    ->deselectRecordsAfterCompletion()
                    ->action(fn (BulkAction $action, Collection $records, PhotoManager $photos) => Jalankan::aksi(
                        $action,
                        fn () => $photos->detachFromAssets($records->pluck('id')->all(), auth()->user()),
                        'Aset kembali memakai foto model',
                    )),
            ])
            ->emptyStateHeading('Tidak ada aset')
            ->emptyStateDescription('Ubah pencarian atau filter, atau tambahkan aset lewat tombol di kanan atas.');
    }

    /** Urut nama lengkap lokasi, supaya turunan berada di dekat induknya. */
    private static function urutLokasi(Builder $query, string $direction, PohonLokasi $pohon): Builder
    {
        $ids = implode(',', $pohon->urut());

        return $query->orderByRaw("array_position(ARRAY[{$ids}]::bigint[], assets.location_id) ".($direction === 'desc' ? 'desc' : 'asc'));
    }

    private static function urutKategori(Builder $query, string $direction): Builder
    {
        $kategori = fn (string $column): Builder => CatalogItem::query()
            ->join('categories', 'categories.id', '=', 'catalog_items.category_id')
            ->whereColumn('catalog_items.id', 'assets.catalog_item_id')
            ->select("categories.{$column}");

        return $query->orderBy($kategori('name'), $direction)->orderBy($kategori('id'), $direction);
    }

    /** @return array<int, string|HtmlString> */
    private static function pilihanFoto(int $catalogItemId, ?Asset $record): array
    {
        $pilihan = [0 => 'Ikut sampul model'];

        foreach (Photo::query()->where('catalog_item_id', $catalogItemId)->orderBy('id')->get() as $index => $photo) {
            $pilihan[$photo->id] = FotoBarang::label($photo, $photo->caption ?? 'Foto '.($index + 1));
        }

        if ($record?->photo !== null && $record->photo->catalog_item_id === null) {
            $pilihan[$record->photo->id] = FotoBarang::label($record->photo, 'Foto khusus aset ini');
        }

        return $pilihan;
    }

    /** @return array<int, HtmlString> */
    private static function pilihanMassal(Collection $records): array
    {
        return Photo::query()->whereIn('catalog_item_id', $records->pluck('catalog_item_id')->unique())
            ->with('catalogItem')->orderBy('catalog_item_id')->orderBy('id')->get()
            ->mapWithKeys(fn (Photo $photo) => [
                $photo->id => FotoBarang::label($photo, $photo->catalogItem->name.($photo->caption ? ", {$photo->caption}" : '')),
            ])->all();
    }

    public static function getPages(): array
    {
        return ['index' => ManageAssets::route('/')];
    }
}
