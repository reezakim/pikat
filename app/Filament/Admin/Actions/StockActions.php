<?php

namespace App\Filament\Admin\Actions;

use App\Filament\Support\Jalankan;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\StockBalance;
use App\Services\StockRegistry;
use App\Services\StockService;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/** Aksi stok, dipakai menu Stok dan Meja Toolman. Record-nya StockBalance. */
class StockActions
{
    private const HISTORY = 50;

    public static function tambahJenis(): Action
    {
        return Action::make('tambahJenis')
            ->label('Tambah jenis bahan')
            ->icon(Heroicon::Plus)
            ->visible(fn (): bool => Gate::allows('manage', StockBalance::class))
            ->modalHeading('Tambah jenis bahan')
            ->modalWidth(Width::Large)
            ->schema(fn (): array => [
                ...self::isianJenis(null),
                TextInput::make('initial')->label('Stok awal')
                    ->numeric()->integer()->minValue(0)->maxValue(StockService::MAX)->required()
                    ->helperText('Boleh 0. Setelah ini saldo hanya berubah lewat Tambah stok atau Koreksi.'),
            ])
            ->modalSubmitActionLabel('Tambah jenis bahan')
            ->action(fn (Action $action, array $data, StockRegistry $registry) => Jalankan::aksi(
                $action,
                fn () => $registry->create($data, auth()->user()),
                'Jenis bahan ditambahkan',
            ));
    }

    /** Saldo tidak ada di formulir ini, dan StockRegistry mengabaikannya bila dikirim. */
    public static function ubahJenis(): Action
    {
        return self::base('ubahJenis')
            ->label('Ubah')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->modalHeading(fn (StockBalance $record): string => "Ubah {$record->catalogItem->name}")
            ->fillForm(fn (StockBalance $record): array => [
                ...$record->catalogItem->only(['name', 'manufacturer_id', 'specification', 'category_id', 'low_stock_threshold', 'max_per_request', 'is_active']),
                'unit' => $record->unit,
                'unit_note' => $record->unit_note,
            ])
            ->schema(fn (StockBalance $record): array => [
                ...self::isianJenis($record),
                Toggle::make('is_active')->label('Aktif')->helperText('Matikan untuk menyembunyikan dari siswa. Riwayatnya tetap.'),
            ])
            ->modalSubmitActionLabel('Simpan')
            ->action(fn (Action $action, StockBalance $record, array $data, StockRegistry $registry) => Jalankan::aksi(
                $action,
                fn () => $registry->update($record, $data, auth()->user()),
                'Jenis bahan disimpan',
            ));
    }

    public static function tambah(): Action
    {
        return self::base('tambahStok')
            ->label('Tambah stok')
            ->icon(Heroicon::Plus)
            ->modalHeading(fn (StockBalance $record): string => "Tambah stok {$record->catalogItem->name}")
            ->modalDescription(fn (StockBalance $record): string => "Saldo sekarang {$record->label()}.")
            ->schema([
                TextInput::make('quantity')->label('Jumlah yang ditambahkan')
                    ->numeric()->integer()->minValue(1)->maxValue(StockService::MAX)->required()
                    ->suffix(fn (StockBalance $record): string => $record->unit),
                Textarea::make('note')->label('Catatan (opsional)')->maxLength(1000)->rows(2),
            ])
            ->modalSubmitActionLabel('Tambah stok')
            ->action(fn (Action $action, StockBalance $record, array $data, StockService $stock) => Jalankan::aksi(
                $action,
                fn () => $stock->add($record, auth()->user(), (int) $data['quantity'], $data['note'] ?? null),
                'Stok ditambah',
            ));
    }

    public static function koreksi(): Action
    {
        return self::base('koreksiStok')
            ->label('Koreksi')
            ->icon(Heroicon::OutlinedCalculator)
            ->color('gray')
            ->modalHeading(fn (StockBalance $record): string => "Koreksi stok {$record->catalogItem->name}")
            ->modalDescription(fn (StockBalance $record): string => "Saldo sekarang {$record->label()}. Isi jumlah hasil hitung fisik.")
            ->fillForm(fn (StockBalance $record): array => ['expected' => $record->quantity, 'actual' => $record->quantity])
            ->schema([
                // Saldo yang dilihat petugas. Bila sudah berubah saat disimpan, koreksinya ditolak.
                Hidden::make('expected'),
                TextInput::make('actual')->label('Jumlah sebenarnya')
                    ->numeric()->integer()->minValue(0)->maxValue(StockService::MAX)->required()
                    ->suffix(fn (StockBalance $record): string => $record->unit),
                Textarea::make('note')->label('Catatan')->markAsRequired()->rule('required')->maxLength(1000)->rows(3)
                    ->validationMessages(['required' => 'Catatan koreksi wajib diisi.']),
            ])
            ->modalSubmitActionLabel('Simpan koreksi')
            ->action(fn (Action $action, StockBalance $record, array $data, StockService $stock) => Jalankan::aksi(
                $action,
                fn () => $stock->correct($record, auth()->user(), (int) $data['expected'], (int) $data['actual'], $data['note']),
                'Stok dikoreksi',
            ));
    }

    /** Hanya membaca. */
    public static function riwayat(): Action
    {
        return Action::make('riwayatStok')
            ->label('Riwayat')
            ->icon(Heroicon::OutlinedClock)
            ->color('gray')
            ->visible(fn (?StockBalance $record): bool => $record !== null && Gate::allows('view', $record))
            ->modalHeading(fn (StockBalance $record): string => "Riwayat stok {$record->catalogItem->name}")
            ->modalDescription(self::HISTORY.' pergerakan terakhir, terbaru di atas.')
            ->modalWidth(Width::Large)
            ->modalContent(fn (StockBalance $record) => view('filament.admin.riwayat-stok', [
                'saldo' => $record,
                'pergerakan' => $record->movements()->with(['creator', 'borrowingItem.borrowing'])->limit(self::HISTORY)->get(),
            ]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup');
    }

    /** @return list<TextInput|Select|Textarea> */
    private static function isianJenis(?StockBalance $record): array
    {
        return [
            TextInput::make('name')->label('Nama')->required()->maxLength(255),
            Select::make('manufacturer_id')->label('Merek')->searchable()
                ->options(fn (): array => Manufacturer::query()->orderBy('name')->pluck('name', 'id')->all())
                ->helperText('Kosongkan bila tidak diketahui.'),
            Textarea::make('specification')->label('Spesifikasi')->maxLength(1000)->rows(2),
            Select::make('category_id')->label('Kategori')->required()->searchable()
                ->options(fn (): array => Category::query()
                    ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $record?->catalogItem->category_id))
                    ->orderBy('name')->pluck('name', 'id')->all()),
            TextInput::make('unit')->label('Satuan')->required()->maxLength(255)->helperText('Misal roll, bungkus, atau pcs.'),
            TextInput::make('unit_note')->label('Keterangan kemasan')->maxLength(255)
                ->helperText('Misal "@50 pcs". Hanya keterangan, jumlah tidak dikonversi.'),
            TextInput::make('low_stock_threshold')->label('Ambang stok menipis')
                ->numeric()->integer()->minValue(0)->maxValue(StockService::MAX)
                ->helperText('Kosongkan bila tidak perlu diingatkan.'),
            TextInput::make('max_per_request')->label('Maksimal per permintaan')
                ->numeric()->integer()->minValue(1)->maxValue(CatalogItem::MAX_PER_REQUEST)
                ->helperText('Kosongkan bila tanpa batas.'),
        ];
    }

    private static function base(string $name): Action
    {
        return Action::make($name)
            ->modalWidth(Width::Large)
            ->visible(fn (?StockBalance $record): bool => $record !== null && Gate::allows('manage', $record))
            ->after(fn (Component $livewire) => $livewire->dispatch(BorrowingActions::REFRESH_EVENT));
    }
}
