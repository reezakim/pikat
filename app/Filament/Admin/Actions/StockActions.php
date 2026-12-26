<?php

namespace App\Filament\Admin\Actions;

use App\Filament\Support\Jalankan;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\StockBalance;
use App\Services\StockRegistry;
use App\Services\StockService;
use App\Support\Ringkas;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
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
                'Siswa belum bisa memintanya. Buka lewat menu Katalog, aksi Buka untuk siswa.',
            ));
    }

    /** Saldo tidak ada di formulir ini, dan StockRegistry mengabaikannya bila dikirim. */
    public static function ubahJenis(): Action
    {
        return self::base('ubahJenis')
            ->label('Ubah')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->modalHeading(fn (StockBalance $record): string => 'Ubah '.Ringkas::nama($record->catalogItem))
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
            ->modalHeading(fn (StockBalance $record): string => 'Tambah stok '.Ringkas::nama($record->catalogItem))
            ->modalDescription(fn (StockBalance $record): string => "Saldo sekarang {$record->label()}.")
            ->schema([
                Grid::make(2)->schema([
                    self::isianKemasan('packages', 'contents')->label('Jumlah kemasan')->helperText('Opsional, misal 2 rol.'),
                    self::isianKemasan('contents', 'packages')->label('Isi per kemasan')
                        ->suffix(fn (StockBalance $record): string => $record->unit)->helperText('Misal 305 meter per rol.'),
                ]),
                TextInput::make('quantity')->label('Jumlah yang ditambahkan')
                    ->readOnly(fn (Get $get): bool => self::hasilKemasan($get) !== null)
                    ->numeric()->integer()->minValue(1)->maxValue(StockService::MAX)->required()
                    ->suffix(fn (StockBalance $record): string => $record->unit),
                Textarea::make('note')->label('Catatan (opsional)')->maxLength(1000)->rows(2),
            ])
            ->modalSubmitActionLabel('Tambah stok')
            ->action(fn (Action $action, StockBalance $record, array $data, StockService $stock) => Jalankan::aksi(
                $action,
                fn () => filled($data['packages'] ?? null)
                    ? $stock->addPackages($record, auth()->user(), (int) $data['packages'], (int) $data['contents'], $data['note'] ?? null)
                    : $stock->add($record, auth()->user(), (int) $data['quantity'], $data['note'] ?? null),
                'Stok ditambah',
            ));
    }

    public static function koreksi(): Action
    {
        return self::base('koreksiStok')
            ->label('Koreksi')
            ->icon(Heroicon::OutlinedCalculator)
            ->color('gray')
            ->modalHeading(fn (StockBalance $record): string => 'Koreksi stok '.Ringkas::nama($record->catalogItem))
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

    /** Misal jenis lama dalam rol digabung ke jenis dalam meter. Aturannya ditegakkan StockService. */
    public static function gabung(): Action
    {
        return self::base('gabungStok')
            ->label('Gabungkan ke jenis lain')
            ->icon(Heroicon::OutlinedArrowsPointingIn)
            ->color('gray')
            ->visible(fn (?StockBalance $record): bool => $record !== null && Gate::allows('manage', $record)
                && ($record->catalogItem->is_active || $record->quantity > 0))
            ->modalHeading(fn (StockBalance $record): string => 'Gabungkan '.Ringkas::nama($record->catalogItem))
            ->modalDescription(fn (StockBalance $record): string => "Saldo sekarang {$record->label()}. Semuanya dipindah ke jenis tujuan, lalu jenis ini diarsipkan. Riwayatnya tetap.")
            ->fillForm(fn (StockBalance $record): array => ['expected' => $record->quantity])
            ->schema([
                // Saldo yang dilihat petugas. Bila sudah berubah saat disimpan, penggabungannya ditolak.
                Hidden::make('expected'),
                Select::make('target')->label('Jenis tujuan')->required()->searchable()->live()
                    ->options(fn (StockBalance $record): array => CatalogItem::query()->with('manufacturer')->where('is_active', true)
                        ->where('is_consumable', true)->whereHas('stockBalance')->whereKeyNot($record->catalog_item_id)
                        ->orderBy('name')->orderBy('id')->get()->mapWithKeys(fn (CatalogItem $item): array => [$item->id => Ringkas::lengkap($item)])->all()),
                TextInput::make('contents')
                    ->label(fn (StockBalance $record): string => "Isi 1 {$record->unit}")
                    ->numeric()->integer()->minValue(1)->maxValue(StockService::MAX)->required()->live(debounce: 400)
                    ->suffix(fn (Get $get): ?string => self::tujuan($get('target'))?->unit)
                    ->helperText('Misal 305 untuk rol 305 meter, atau 50 untuk bungkus isi 50 pcs.'),
                TextEntry::make('hasil')->label('Hasil')
                    ->state(fn (Get $get, StockBalance $record): string => self::hasilGabung($get, $record)),
            ])
            ->modalSubmitActionLabel('Gabungkan')
            ->action(fn (Action $action, StockBalance $record, array $data, StockService $stock) => Jalankan::aksi(
                $action,
                fn () => $stock->merge($record, (int) $data['target'], (int) $data['contents'], (int) $data['expected'], auth()->user()),
                'Stok digabungkan',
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
            ->modalHeading(fn (StockBalance $record): string => 'Riwayat stok '.Ringkas::nama($record->catalogItem))
            ->modalDescription(self::HISTORY.' pergerakan terakhir, terbaru di atas.')
            ->modalWidth(Width::Large)
            ->modalContent(fn (StockBalance $record) => view('filament.admin.riwayat-stok', [
                'saldo' => $record,
                'pergerakan' => $record->movements()->with(['creator', 'borrowingItem.borrowing'])->limit(self::HISTORY)->get(),
            ]))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup');
    }

    private static function isianKemasan(string $name, string $pair): TextInput
    {
        return TextInput::make($name)
            ->numeric()->integer()->minValue(1)->maxValue(StockService::MAX)->requiredWith($pair)->live(debounce: 400)
            ->validationMessages(['required_with' => 'Isi jumlah kemasan dan isinya, atau kosongkan keduanya.'])
            ->afterStateUpdated(function (Get $get, Set $set): void {
                $hasil = self::hasilKemasan($get);

                if ($hasil !== null) {
                    $set('quantity', $hasil);
                }
            });
    }

    private static function hasilKemasan(Get $get): ?int
    {
        $jumlah = self::angka($get('packages'));
        $isi = self::angka($get('contents'));

        return $jumlah === null || $isi === null ? null : $jumlah * $isi;
    }

    private static function hasilGabung(Get $get, StockBalance $record): string
    {
        $tujuan = self::tujuan($get('target'));
        $isi = self::angka($get('contents'));
        $saldo = (int) $get('expected');

        if ($tujuan === null || $isi === null) {
            return 'Pilih jenis tujuan dan isi satuannya dulu.';
        }

        $tambah = $saldo * $isi;

        return "{$saldo} {$record->unit} x {$isi} {$tujuan->unit} = {$tambah} {$tujuan->unit}. "
            .'Saldo '.Ringkas::nama($tujuan->catalogItem)." dari {$tujuan->quantity} menjadi ".($tujuan->quantity + $tambah)." {$tujuan->unit}.";
    }

    private static function tujuan(mixed $id): ?StockBalance
    {
        $id = self::angka($id);

        return $id === null ? null : StockBalance::query()->with('catalogItem')->where('catalog_item_id', $id)->first();
    }

    /** Bilangan bulat mulai dari 1 dalam batas stok, selain itu null. */
    private static function angka(mixed $nilai): ?int
    {
        $angka = filter_var($nilai, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => StockService::MAX]]);

        return $angka === false ? null : $angka;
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
            TextInput::make('unit')->label('Satuan')->required()->maxLength(255)->helperText('Satuan terkecil yang diminta siswa, misal meter atau pcs.'),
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
