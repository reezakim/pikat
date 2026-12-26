<?php

namespace App\Filament\Admin\Resources;

use App\Enums\FollowUpStatus;
use App\Filament\Admin\Resources\FollowUpResource\Pages;
use App\Filament\Support\Polling;
use App\Filament\Support\TurDemo;
use App\Models\FollowUp;
use App\Support\Ringkas;
use App\Support\Waktu;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Kasus yang sudah diteruskan. Kaprog dan Admin bertindak, Toolman hanya membaca. */
class FollowUpResource extends Resource
{
    protected static ?string $model = FollowUp::class;

    protected static ?string $slug = 'tindak-lanjut';

    protected static ?string $modelLabel = 'tindak lanjut';

    protected static ?string $pluralModelLabel = 'Tindak lanjut';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static string|UnitEnum|null $navigationGroup = 'Operasional';

    protected static ?int $navigationSort = 3;

    /** Penanda tur demo (App\Filament\Support\TurDemo). Kosong di luar demo. */
    public static function getNavigationItems(): array
    {
        return TurDemo::tandaiNavigasi(parent::getNavigationItems(), 'nav-tindak-lanjut');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('status', '!=', FollowUpStatus::Open)
            ->with(['student', 'asset', 'borrowingItem.catalogItem', 'borrowingItem.borrowing']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->poll(fn ($livewire): ?string => Polling::bila($livewire))
            // Ikut disegarkan saat ada sinyal real time (public/js/pikat-realtime.js).
            ->extraAttributes(['data-pikat-segar' => ''])
            ->stackedOnMobile()
            ->columns([
                TextColumn::make('student.name')->label('Peminjam')->searchable()->description(fn (FollowUp $record): string => $record->student->keteranganPeminjam()),
                TextColumn::make('barang')->label('Barang')->wrap()
                    ->state(fn (FollowUp $record): string => Ringkas::nama($record->borrowingItem->catalogItem))
                    ->description(fn (FollowUp $record) => $record->asset->inventory_number),
                TextColumn::make('damage_notes')->label('Catatan Toolman')->wrap()->limit(80),
                TextColumn::make('diteruskan')->label('Diteruskan')->state(fn (FollowUp $record) => Waktu::tampil($record->forwarded_at))->wrap(),
                TextColumn::make('status')->label('Status')->badge(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->multiple()
                    ->options(collect(FollowUpStatus::cases())->reject(fn (FollowUpStatus $status) => $status === FollowUpStatus::Open)
                        ->mapWithKeys(fn (FollowUpStatus $status) => [$status->value => $status->getLabel()])->all()),
            ])
            ->defaultSort('id', 'desc')
            ->recordActions([
                Action::make('lihat')->label('Lihat')->icon(Heroicon::OutlinedEye)
                    // Tur demo hanya menunjuk kasus dari ceritanya sendiri.
                    ->extraAttributes(fn (FollowUp $record): array => TurDemo::tandaPinjaman('aksi-lihat', $record->borrowingItem->borrowing_id))
                    ->url(fn (FollowUp $record): string => self::getUrl('lihat', ['record' => $record])),
            ])
            ->emptyStateHeading('Tidak ada tindak lanjut')
            ->emptyStateDescription('Laporan kerusakan yang diteruskan Toolman muncul di sini.');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListFollowUps::route('/'),
            'lihat' => Pages\ViewFollowUp::route('/{record}'),
        ];
    }
}
