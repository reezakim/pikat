<?php

namespace App\Filament\Admin\Actions;

use App\Enums\BorrowingItemStatus;
use App\Enums\BorrowingStatus;
use App\Enums\ConditionStatus;
use App\Enums\InspectionResult;
use App\Filament\Support\IsianTenggat;
use App\Filament\Support\Jalankan;
use App\Filament\Support\TurDemo;
use App\Models\Asset;
use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Models\CatalogItem;
use App\Services\BorrowingWorkflow;
use App\Services\ConsumableWorkflow;
use App\Services\LoanGroups;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/** Aksi Toolman, dipakai bersama oleh Meja Toolman dan halaman Pengajuan. */
class BorrowingActions
{
    /** Antrean lain di Meja Toolman memuat ulang setelah event ini. */
    public const REFRESH_EVENT = 'meja-diperbarui';

    public static function review(): Action
    {
        return self::base('tinjau', BorrowingStatus::PendingApproval)
            ->label('Tinjau')
            ->extraAttributes(fn (?Borrowing $record): array => TurDemo::tandaPinjaman('aksi-tinjau', $record?->id))
            ->extraModalWindowAttributes(fn (?Borrowing $record): array => TurDemo::tandaPinjaman('jendela-tinjau', $record?->id))
            ->icon(Heroicon::ClipboardDocumentCheck)
            ->modalHeading('Tinjau pengajuan')
            ->modalWidth(Width::TwoExtraLarge)
            ->stickyModalFooter()
            ->fillForm(fn (Borrowing $record): array => $record->isRequest()
                ? collect(self::quantityLimits($record))->mapWithKeys(fn (int $batas, int $id): array => ["jumlah_{$id}" => $batas])->all()
                : ['approved_due_at' => $record->requested_due_at])
            ->schema(fn (Borrowing $record): array => $record->isRequest() ? self::quantityInputs($record) : [
                ...self::unitPickers($record),
                IsianTenggat::buat('approved_due_at', __('peminjaman.waktu_kembali_disetujui'), __('peminjaman.bantuan_disetujui')),
            ])
            ->modalSubmitActionLabel('Setujui')
            ->extraModalFooterActions([self::reject()->cancelParentActions()])
            ->action(function (Action $action, Borrowing $record, array $data, BorrowingWorkflow $workflow, ConsumableWorkflow $consumables): void {
                if ($record->isRequest()) {
                    $quantities = $record->items->mapWithKeys(fn (BorrowingItem $item): array => [$item->id => (int) $data["jumlah_{$item->id}"]])->all();

                    Jalankan::aksi(
                        $action,
                        fn () => $consumables->approve($record, auth()->user(), $quantities),
                        'Permintaan disetujui',
                        'Stok berkurang saat barang diserahkan.',
                    );

                    return;
                }

                $allocations = [];

                // Baris yang tidak kebagian unit berarti tidak diberikan.
                foreach (self::requestedGroups($record) as $items) {
                    foreach (array_values($data["unit_{$items->first()->id}"] ?? []) as $index => $unit) {
                        $allocations[$items[$index]->id] = (int) $unit;
                    }
                }

                Jalankan::aksi(
                    $action,
                    fn () => $workflow->approve($record, auth()->user(), $allocations, Carbon::parse($data['approved_due_at'], 'UTC')),
                    'Pengajuan disetujui',
                    count($allocations) === $record->items->count()
                        ? 'Unit sudah dialokasikan. Serahkan saat siswa datang mengambil.'
                        : 'Disetujui '.count($allocations)." dari {$record->items->count()} unit yang diminta. Serahkan saat siswa datang mengambil.",
                );
            });
    }

    public static function reject(): Action
    {
        return self::base('tolak', BorrowingStatus::PendingApproval)
            ->label('Tolak')
            ->icon(Heroicon::XMark)
            ->color('danger')
            ->outlined()
            ->modalHeading('Tolak pengajuan')
            ->modalWidth(Width::Large)
            ->schema([
                Textarea::make('reason')
                    ->label('Alasan penolakan')
                    ->markAsRequired()
                    ->rule('required')
                    ->maxLength(1000)
                    ->rows(3)
                    ->validationMessages(['required' => 'Alasan penolakan wajib diisi supaya siswa tahu langkah berikutnya.'])
                    ->helperText('Siswa akan membaca alasan ini.'),
            ])
            ->modalSubmitActionLabel('Tolak pengajuan')
            ->action(fn (Action $action, Borrowing $record, array $data, BorrowingWorkflow $workflow) => Jalankan::aksi(
                $action,
                fn () => $workflow->reject($record, auth()->user(), $data['reason']),
                'Pengajuan ditolak',
                'Alasannya sudah tercatat dan bisa dibaca siswa.',
            ));
    }

    public static function checkout(): Action
    {
        return self::base('serahkan', BorrowingStatus::Approved)
            ->label('Serahkan')
            ->extraAttributes(fn (?Borrowing $record): array => TurDemo::tandaPinjaman('aksi-serahkan', $record?->id))
            ->extraModalWindowAttributes(fn (?Borrowing $record): array => TurDemo::tandaPinjaman('jendela-serahkan', $record?->id))
            ->icon(Heroicon::ArrowUpRight)
            ->modalHeading('Serahkan barang')
            ->modalWidth(Width::Large)
            ->schema([
                Textarea::make('notes')
                    ->label(fn (Borrowing $record): string => $record->isRequest() ? 'Catatan (opsional)' : 'Catatan kondisi awal (opsional)')
                    ->maxLength(1000)
                    ->rows(2)
                    ->helperText(fn (Borrowing $record): string => $record->isRequest()
                        ? 'Stok langsung berkurang dan permintaan selesai.'
                        : 'Kondisi setiap unit saat ini ikut tersimpan otomatis.'),
            ])
            ->modalSubmitActionLabel('Serahkan')
            ->action(fn (Action $action, Borrowing $record, array $data, BorrowingWorkflow $workflow, ConsumableWorkflow $consumables) => Jalankan::aksi(
                $action,
                fn () => $record->isRequest()
                    ? $consumables->handover($record, auth()->user(), $data['notes'] ?? null)
                    : $workflow->checkout($record, auth()->user(), $data['notes'] ?? null),
                'Barang diserahkan',
                $record->isRequest() ? 'Stok sudah dikurangi, permintaan selesai.' : 'Status sekarang: Sedang dipinjam.',
            ));
    }

    public static function receive(): Action
    {
        return self::base('terima', BorrowingStatus::Active)
            ->label('Terima kembali')
            ->extraAttributes(fn (?Borrowing $record): array => TurDemo::tandaPinjaman('aksi-terima', $record?->id))
            ->extraModalWindowAttributes(fn (?Borrowing $record): array => TurDemo::tandaPinjaman('jendela-terima', $record?->id))
            ->icon(Heroicon::InboxArrowDown)
            ->modalHeading('Terima kembali')
            ->modalWidth(Width::Large)
            ->fillForm(fn (Borrowing $record): array => ['items' => array_keys(self::issuedOptions($record))])
            ->schema([
                CheckboxList::make('items')
                    ->label('Unit yang diterima sekarang')
                    ->options(fn (Borrowing $record): array => self::issuedOptions($record))
                    ->required()
                    ->validationMessages(['required' => 'Pilih minimal satu unit yang diterima.'])
                    ->helperText('Hapus centang pada unit yang belum dikembalikan.'),
            ])
            ->modalSubmitActionLabel('Terima kembali')
            ->action(fn (Action $action, Borrowing $record, array $data, BorrowingWorkflow $workflow) => Jalankan::aksi(
                $action,
                fn () => $workflow->receive($record, auth()->user(), $data['items']),
                'Barang diterima',
                'Unit belum tersedia sampai pemeriksaan selesai.',
            ));
    }

    /** Pemeriksaan per unit, record-nya BorrowingItem. */
    public static function inspect(): Action
    {
        return Action::make('periksa')
            ->label('Periksa')
            ->extraAttributes(fn (?BorrowingItem $record): array => TurDemo::tandaPinjaman('aksi-periksa', $record?->borrowing_id))
            ->extraModalWindowAttributes(fn (?BorrowingItem $record): array => TurDemo::tandaPinjaman('jendela-periksa', $record?->borrowing_id))
            ->icon(Heroicon::MagnifyingGlass)
            ->button()
            ->visible(fn (BorrowingItem $record): bool => Gate::allows('process', Borrowing::class)
                && in_array($record->item_status, [BorrowingItemStatus::ReturnReceived, BorrowingItemStatus::InspectionPending], true))
            ->modalHeading('Periksa barang')
            ->modalWidth(Width::Large)
            ->modalContent(fn (BorrowingItem $record) => view('filament.partials.ringkasan', [
                'borrowing' => $record->borrowing,
                'items' => collect([$record]),
            ]))
            ->fillForm(fn (BorrowingItem $record): array => [
                'result' => InspectionResult::Passed->value,
                'condition' => $record->asset->condition_status->isBorrowable() ? $record->asset->condition_status->value : null,
            ])
            ->schema([
                Radio::make('result')
                    ->label('Hasil pemeriksaan')
                    ->options(InspectionResult::class)
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (Set $set, $state) => $set('condition', self::isDamaged($state) ? ConditionStatus::Damaged->value : null)),
                Radio::make('condition')
                    ->label('Kondisi fisik sekarang')
                    ->options(fn (Get $get): array => collect(self::isDamaged($get('result'))
                        ? [ConditionStatus::Damaged]
                        : [ConditionStatus::Good, ConditionStatus::Fair])
                        ->mapWithKeys(fn (ConditionStatus $condition) => [$condition->value => $condition->getLabel()])->all())
                    ->required(),
                Textarea::make('notes')
                    ->label(fn (Get $get): string => self::isDamaged($get('result')) ? 'Catatan kerusakan' : 'Catatan (opsional)')
                    ->required(fn (Get $get): bool => self::isDamaged($get('result')))
                    ->maxLength(1000)
                    ->rows(3),
            ])
            ->modalSubmitActionLabel('Selesai periksa')
            ->action(function (Action $action, BorrowingItem $record, array $data, BorrowingWorkflow $workflow): void {
                $result = $data['result'] instanceof InspectionResult ? $data['result'] : InspectionResult::from($data['result']);

                Jalankan::aksi(
                    $action,
                    fn () => $workflow->inspect($record, auth()->user(), $result, ConditionStatus::from($data['condition']), $data['notes'] ?? null),
                    'Pemeriksaan selesai',
                    $result === InspectionResult::Passed
                        ? "{$record->asset->inventory_number} kembali tersedia."
                        : "{$record->asset->inventory_number} masuk perbaikan dan perlu tindak lanjut.",
                );
            })
            ->after(fn (Component $livewire) => $livewire->dispatch(self::REFRESH_EVENT));
    }

    /** Beberapa unit layak dari satu transaksi. Record-nya salah satu BorrowingItem yang menunggu diperiksa. */
    public static function inspectMany(): Action
    {
        return Action::make('periksaSekaligus')
            ->label('Periksa sekaligus')
            ->icon(Heroicon::ClipboardDocumentCheck)
            ->button()
            ->outlined()
            ->visible(fn (BorrowingItem $record): bool => Gate::allows('process', Borrowing::class) && count(self::receivedOptions($record)) > 1)
            ->modalHeading('Periksa sekaligus')
            ->modalDescription('Hanya untuk unit yang layak dengan kondisi yang sama. Unit rusak diperiksa satu per satu lewat Periksa.')
            ->modalWidth(Width::Large)
            ->fillForm(fn (BorrowingItem $record): array => ['items' => array_keys(self::receivedOptions($record))])
            ->schema([
                CheckboxList::make('items')
                    ->label('Unit yang layak')
                    ->options(fn (BorrowingItem $record): array => self::receivedOptions($record))
                    ->required()
                    ->validationMessages(['required' => 'Pilih minimal satu unit yang diperiksa.'])
                    ->helperText('Hapus centang pada unit yang rusak atau kondisinya berbeda.'),
                Radio::make('condition')
                    ->label('Kondisi fisik sekarang')
                    ->options(collect([ConditionStatus::Good, ConditionStatus::Fair])
                        ->mapWithKeys(fn (ConditionStatus $condition) => [$condition->value => $condition->getLabel()])->all())
                    ->required()
                    ->validationMessages(['required' => 'Pilih kondisinya.']),
                Textarea::make('notes')->label('Catatan (opsional)')->maxLength(1000)->rows(2),
            ])
            ->modalSubmitActionLabel('Selesai periksa')
            ->action(fn (Action $action, BorrowingItem $record, array $data, BorrowingWorkflow $workflow) => Jalankan::aksi(
                $action,
                fn () => $workflow->inspectMany($record->borrowing, auth()->user(), $data['items'], ConditionStatus::from($data['condition']), $data['notes'] ?? null),
                'Pemeriksaan selesai',
                count($data['items']).' unit kembali tersedia.',
            ))
            ->after(fn (Component $livewire) => $livewire->dispatch(self::REFRESH_EVENT));
    }

    private static function base(string $name, BorrowingStatus $status): Action
    {
        return Action::make($name)
            ->button()
            ->visible(fn (?Borrowing $record): bool => $record?->status === $status && Gate::allows('process', Borrowing::class))
            ->modalContent(fn (Borrowing $record) => view('filament.partials.ringkasan', [
                'borrowing' => $record,
                'items' => $record->items,
            ]))
            ->after(function (Borrowing $record, Component $livewire): void {
                $record->refresh()->load(['user', 'approver', 'items.catalogItem', 'items.asset', 'items.returnInspection', 'items.followUp.resolver', 'items.followUp.asset']);
                $livewire->dispatch(self::REFRESH_EVENT);
            });
    }

    /**
     * Item per kelompok barang. Isian unitnya bernama unit_{id item pertama}.
     *
     * @return Collection<string, Collection<int, BorrowingItem>>
     */
    private static function requestedGroups(Borrowing $record): Collection
    {
        return $record->items->toBase()->groupBy(fn (BorrowingItem $item): string => $item->groupKey());
    }

    /** @return array<int, CheckboxList> satu daftar per kelompok barang */
    private static function unitPickers(Borrowing $record): array
    {
        $choices = app(LoanGroups::class)->choices($record->items);
        $assets = Asset::query()
            ->whereIn('catalog_item_id', array_merge(...array_values($choices)))
            ->with(['location', 'activeAllocations', 'catalogItem.manufacturer'])
            ->orderBy('inventory_number')
            ->get()
            // Unit layak di atas, unit tidak layak di bawah beserta alasannya.
            ->sortBy(fn (Asset $asset) => $asset->allocationBlockReason() === null ? 0 : 1);

        return self::requestedGroups($record)->map(function (Collection $items, string $key) use ($assets, $choices): CheckboxList {
            $units = $assets->whereIn('catalog_item_id', $choices[$key]);
            $blocked = $units->mapWithKeys(fn (Asset $asset) => [$asset->id => $asset->allocationBlockReason()])->filter();
            $wanted = $items->count();

            return CheckboxList::make("unit_{$items->first()->id}")
                ->label("{$items->first()->studentName()}: ".($wanted === 1 ? 'pilih 1 unit' : "pilih sampai {$wanted} unit"))
                ->helperText($wanted === 1
                    ? 'Tidak dicentang berarti barang ini tidak diberikan.'
                    : "Diminta {$wanted} unit. Yang tidak dicentang berarti tidak diberikan.")
                ->options($units->mapWithKeys(fn (Asset $asset) => [
                    $asset->id => "{$asset->inventory_number}, kondisi {$asset->condition_status->getLabel()}",
                ])->all())
                ->descriptions($units->mapWithKeys(fn (Asset $asset) => [
                    $asset->id => $asset->catalogItem->fullName().'. '.($blocked->get($asset->id) ?? $asset->location->name),
                ])->all())
                ->disableOptionWhen(fn (string $value): bool => $blocked->has((int) $value))
                ->searchable($units->count() > 8)
                ->searchPrompt('Cari nomor, merek, atau model')
                ->noSearchResultsMessage('Tidak ada unit yang cocok.')
                ->maxItems($wanted)
                ->validationMessages(['max' => "Paling banyak {$wanted} unit, sesuai yang diminta."])
                ->extraAttributes(['class' => 'pikat-pilih-unit']);
        })->values()->all();
    }

    /** @return array<int, TextInput> */
    private static function quantityInputs(Borrowing $record): array
    {
        $catalog = self::catalogStock($record);
        $limits = self::quantityLimits($record);

        return $record->items->map(function (BorrowingItem $item) use ($catalog, $limits): TextInput {
            $barang = $catalog[$item->catalog_item_id];
            $batas = $limits[$item->id];

            return TextInput::make("jumlah_{$item->id}")
                ->label("Jumlah {$barang->name} yang diberikan")
                ->numeric()->integer()->minValue(0)->maxValue($batas)->required()
                ->suffix($item->unit_snapshot)
                ->helperText('Diminta '.$item->quantityText((int) $item->quantity_requested)
                    .', tersedia '.$item->quantityText($barang->availableStock()).'. Isi 0 bila tidak diberikan.')
                ->validationMessages(['max' => 'Paling banyak '.$item->quantityText($batas).'.', 'min' => 'Paling sedikit 0.']);
        })->all();
    }

    /** @return array<int, int> [borrowing_item_id => jumlah terbanyak yang boleh diberikan] */
    private static function quantityLimits(Borrowing $record): array
    {
        $catalog = self::catalogStock($record);

        return $record->items->mapWithKeys(function (BorrowingItem $item) use ($catalog): array {
            $barang = $catalog[$item->catalog_item_id];

            return [$item->id => min(array_filter(
                [(int) $item->quantity_requested, $barang->availableStock(), $barang->max_per_request],
                fn (?int $nilai): bool => $nilai !== null,
            ))];
        })->all();
    }

    /** @return EloquentCollection<int, CatalogItem> */
    private static function catalogStock(Borrowing $record): EloquentCollection
    {
        return CatalogItem::query()->withStock()->whereKey($record->items->pluck('catalog_item_id'))->get()->keyBy('id');
    }

    /** @return array<int, string> */
    private static function issuedOptions(Borrowing $record): array
    {
        return $record->items
            ->where('item_status', BorrowingItemStatus::Issued)
            ->mapWithKeys(fn (BorrowingItem $item) => [$item->id => $item->unitLabel()])->all();
    }

    /** @return array<int, string> unit setransaksi yang sudah diterima dan belum diperiksa */
    private static function receivedOptions(BorrowingItem $record): array
    {
        return $record->borrowing->items
            ->whereIn('item_status', [BorrowingItemStatus::ReturnReceived, BorrowingItemStatus::InspectionPending])
            ->mapWithKeys(fn (BorrowingItem $item) => [$item->id => $item->unitLabel()])->all();
    }

    private static function isDamaged(mixed $state): bool
    {
        return $state === InspectionResult::Damaged || $state === InspectionResult::Damaged->value;
    }
}
