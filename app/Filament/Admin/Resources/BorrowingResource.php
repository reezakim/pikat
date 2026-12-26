<?php

namespace App\Filament\Admin\Resources;

use App\Enums\BorrowingItemStatus;
use App\Filament\Admin\Filters\BorrowingFilters;
use App\Filament\Admin\Resources\BorrowingResource\Pages;
use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Models\DueExtension;
use App\Support\Waktu;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class BorrowingResource extends Resource
{
    protected static ?string $model = Borrowing::class;

    protected static ?string $slug = 'pengajuan';

    protected static ?string $modelLabel = 'pengajuan';

    protected static ?string $pluralModelLabel = 'Pengajuan';

    protected static ?string $recordTitleAttribute = 'transaction_number';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Operasional';

    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['user', 'items.catalogItem', 'items.asset', 'items.returnInspection', 'items.followUp.resolver', 'items.followUp.asset', 'approver', 'extensions']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('transaction_number')
                    ->label('Nomor')
                    ->extraAttributes(['class' => 'pikat-nomor'])
                    ->searchable(query: fn (Builder $query, string $search) => $query->search($search)),
                TextColumn::make('type')->label('Jenis')->badge(),
                TextColumn::make('user.name')->label('Siswa')->description(fn (Borrowing $record) => $record->user->class_name),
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
            ->emptyStateDescription('Pengajuan dari siswa akan tercatat di sini.');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Pengajuan')->columns(['sm' => 2])->columnSpanFull()->schema([
                TextEntry::make('status')->label('Status')->badge(),
                TextEntry::make('type')->label('Jenis')->badge(),
                TextEntry::make('transaction_number')->label('Nomor')->extraAttributes(['class' => 'pikat-nomor']),
                TextEntry::make('user.name')->label('Siswa'),
                TextEntry::make('user.class_name')->label('Kelas')->placeholder('Belum diisi'),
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
                    TextEntry::make('reason')->label('Alasan siswa'),
                    TextEntry::make('lama')->label(__('peminjaman.waktu_kembali_sebelumnya'))->state(fn (DueExtension $record) => Waktu::tampil($record->previous_due_at)),
                    TextEntry::make('minta')->label('Diminta')->state(fn (DueExtension $record) => Waktu::tampil($record->requested_due_at)),
                    TextEntry::make('diberi')->label(__('peminjaman.waktu_kembali_baru'))->state(fn (DueExtension $record) => Waktu::tampil($record->granted_due_at)),
                    TextEntry::make('decision_note')->label('Alasan penolakan')->placeholder('-'),
                ]),
            RepeatableEntry::make('items')->label('Barang')->columnSpanFull()->columns(['sm' => 2])->schema([
                TextEntry::make('barang')->label('Barang')->state(fn (BorrowingItem $record): string => $record->staffName()),
                TextEntry::make('asset.inventory_number')->label('Unit')
                    ->placeholder(fn (BorrowingItem $record): string => $record->item_status === BorrowingItemStatus::Rejected ? 'Tidak diberikan' : 'Belum dipilih')->extraAttributes(['class' => 'pikat-nomor'])
                    ->hidden(fn (BorrowingItem $record): bool => $record->isRequest()),
                TextEntry::make('jumlah')->label('Jumlah')->state(fn (BorrowingItem $record): string => ucfirst($record->quantityDetail()))
                    ->visible(fn (BorrowingItem $record): bool => $record->isRequest()),
                TextEntry::make('item_status')->label('Status')->badge(),
                TextEntry::make('batas')->label('Batas jam')->badge()->color('warning')->icon(Heroicon::Clock)
                    ->state(fn (BorrowingItem $record): ?string => $record->cutoffLabel())
                    ->visible(fn (BorrowingItem $record): bool => $record->after_cutoff),
                TextEntry::make('diterima')->label('Diterima kembali')->state(fn (BorrowingItem $record) => Waktu::tampil($record->returnInspection?->received_at))
                    ->hidden(fn (BorrowingItem $record): bool => $record->isRequest()),
                TextEntry::make('diperiksa')->label('Selesai diperiksa')->state(fn (BorrowingItem $record) => Waktu::tampil($record->returnInspection?->completed_at))
                    ->hidden(fn (BorrowingItem $record): bool => $record->isRequest()),
                TextEntry::make('returnInspection.notes')->label('Catatan pemeriksaan')->placeholder('-')
                    ->hidden(fn (BorrowingItem $record): bool => $record->isRequest()),
                TextEntry::make('kerusakan')->label('Riwayat kerusakan')->columnSpanFull()
                    ->state(fn (BorrowingItem $record): ?string => $record->followUp?->historyLine())
                    ->visible(fn (BorrowingItem $record): bool => $record->followUp !== null),
            ]),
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
