<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Filters\BorrowingFilters;
use App\Filament\Admin\Resources\BorrowingResource\Pages;
use App\Models\Borrowing;
use App\Models\DueExtension;
use App\Support\Waktu;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class BorrowingResource extends Resource
{
    protected static ?string $model = Borrowing::class;

    protected static ?string $slug = 'pengajuan';

    protected static ?string $modelLabel = 'pengajuan';

    protected static ?string $pluralModelLabel = 'Pengajuan';

    protected static ?string $recordTitleAttribute = 'transaction_number';

    protected static bool $isGloballySearchable = true;

    protected static int $globalSearchResultsLimit = 6;

    protected static ?bool $isGlobalSearchForcedCaseInsensitive = true;

    protected static ?int $globalSearchSort = 2;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Operasional';

    protected static ?int $navigationSort = 2;

    /** @return array<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['transaction_number', 'user.name', 'user.class_name'];
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->select(['borrowings.id', 'borrowings.user_id', 'borrowings.transaction_number', 'borrowings.type', 'borrowings.status'])
            ->with(['user:id,role_id,name,class_name', 'user.role:id,name']);
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        /** @var Borrowing $record */
        return [
            'Peminjam' => "{$record->user->name} ({$record->user->keteranganPeminjam()})",
            'Status' => $record->status->getLabel(),
        ];
    }

    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        if (! static::canView($record)) {
            return null;
        }

        return static::getUrl('view', ['record' => $record]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['user', 'items.catalogItem', 'items.asset', 'items.returnInspection', 'items.components', 'items.followUp.resolver', 'items.followUp.asset', 'approver', 'extensions']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->columns([
                TextColumn::make('transaction_number')
                    ->label('Nomor')
                    ->extraAttributes(['class' => 'pikat-nomor'])
                    ->searchable(query: fn (Builder $query, string $search) => $query->search($search)),
                // Sudah terbaca dari awalan nomornya: PJM atau PMT.
                TextColumn::make('type')->label('Jenis')->badge()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('user.name')->label('Peminjam')->description(fn (Borrowing $record): string => $record->user->keteranganPeminjam()),
                TextColumn::make('barang')->label('Barang')->state(fn (Borrowing $record) => $record->itemSummary())->wrap(),
                TextColumn::make('tenggat')->label(__('peminjaman.waktu_kembali'))->state(fn (Borrowing $record) => Waktu::tampil($record->dueAt()))->wrap(),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->searchPlaceholder('Nama, kelas, nomor, barang')
            ->filters(BorrowingFilters::semua())
            ->filtersFormColumns(['default' => 1, 'sm' => 2])
            ->filtersFormWidth(Width::TwoExtraLarge)
            ->filtersFormMaxHeight('70vh')
            ->filtersResetAction(fn (Action $action) => $action->label('Hapus filter'))
            ->filtersRemoveAllAction(fn (Action $action) => $action->label('Hapus filter')->tooltip('Hapus filter'))
            ->persistFiltersInSession()
            ->defaultSort('id', 'desc')
            ->recordActions([ViewAction::make()->label('Lihat')])
            ->emptyStateHeading('Belum ada pengajuan')
            ->emptyStateDescription('Pengajuan akan tercatat di sini.');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Pengajuan')->columns(['sm' => 2])->columnSpanFull()->schema([
                TextEntry::make('status')->label('Status')->badge(),
                TextEntry::make('type')->label('Jenis')->badge(),
                TextEntry::make('transaction_number')->label('Nomor')->extraAttributes(['class' => 'pikat-nomor']),
                TextEntry::make('user.name')->label('Peminjam'),
                TextEntry::make('keterangan')->label('Kelas atau peran')->state(fn (Borrowing $record): string => $record->user->keteranganPeminjam()),
                TextEntry::make('purpose')->label('Tujuan')->columnSpanFull(),
                TextEntry::make('diajukan')->label('Diajukan')->state(fn (Borrowing $record) => Waktu::tampil($record->requested_at)),
                TextEntry::make('diminta')->label(__('peminjaman.waktu_kembali_diminta'))->state(fn (Borrowing $record) => Waktu::tampil($record->requested_due_at))
                    ->hidden(fn (Borrowing $record): bool => $record->isRequest()),
                TextEntry::make('disetujui')->label(__('peminjaman.waktu_kembali_disetujui'))->state(fn (Borrowing $record) => Waktu::tampil($record->approved_due_at))
                    ->hidden(fn (Borrowing $record): bool => $record->isRequest()),
                TextEntry::make('approver.name')->label('Disetujui oleh')->placeholder('-'),
                TextEntry::make('rejection_reason')->label('Alasan penolakan')->columnSpanFull()
                    ->visible(fn (Borrowing $record) => filled($record->rejection_reason)),
            ]),
            RepeatableEntry::make('extensions')->label('Tambah waktu')->columnSpanFull()->columns(['sm' => 2])
                ->visible(fn (Borrowing $record): bool => $record->extensions->isNotEmpty())
                ->schema([
                    TextEntry::make('status')->label('Status')->badge(),
                    TextEntry::make('reason')->label('Alasan peminjam'),
                    TextEntry::make('lama')->label(__('peminjaman.waktu_kembali_sebelumnya'))->state(fn (DueExtension $record) => Waktu::tampil($record->previous_due_at)),
                    TextEntry::make('minta')->label('Diminta')->state(fn (DueExtension $record) => Waktu::tampil($record->requested_due_at)),
                    TextEntry::make('diberi')->label(__('peminjaman.waktu_kembali_baru'))->state(fn (DueExtension $record) => Waktu::tampil($record->granted_due_at)),
                    TextEntry::make('decision_note')->label('Alasan penolakan')->placeholder('-'),
                ]),
            Section::make('Barang')->columnSpanFull()->schema([View::make('filament.admin.rincian-barang')]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBorrowings::route('/'),
            'view' => Pages\ViewBorrowing::route('/{record}'),
        ];
    }
}
