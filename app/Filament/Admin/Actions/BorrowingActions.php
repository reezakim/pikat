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
use App\Support\Ringkas;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\JsContent;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\GridDirection;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;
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
            ->modalWidth(fn (?Borrowing $record): Width => $record?->isRequest() ? Width::TwoExtraLarge : Width::FourExtraLarge)
            // Barangnya sudah menjadi judul tiap bagian, jadi tidak disebut lagi di ringkasan.
            ->modalContent(fn (Borrowing $record) => view('filament.partials.ringkasan', ['borrowing' => $record, 'barang' => false]))
            ->fillForm(fn (Borrowing $record): array => $record->isRequest()
                ? collect(self::quantityLimits($record))->mapWithKeys(fn (int $batas, int $id): array => ["jumlah_{$id}" => $batas])->all()
                : ['approved_due_at' => $record->requested_due_at])
            ->schema(fn (Borrowing $record): array => $record->isRequest() ? self::quantityInputs($record) : [
                Group::make(self::unitPickers($record))->dense(),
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
                    $id = $items->first()->id;
                    $units = ($data["tanpa_{$id}"] ?? false) ? [] : array_values($data["unit_{$id}"] ?? []);

                    foreach ($units as $index => $unit) {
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
            ->modalWidth(Width::TwoExtraLarge)
            ->schema([
                View::make('filament.partials.daftar-unit')->visible(fn (Borrowing $record): bool => ! $record->isRequest()),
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
            ->modalWidth(Width::TwoExtraLarge)
            ->fillForm(fn (Borrowing $record): array => ['items' => self::issuedItems($record)->modelKeys()])
            ->schema([
                self::unitChecklist('Unit yang diterima sekarang', self::issuedItems(...))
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

    /** Pemeriksaan satu unit dari satu transaksi. Unitnya dipilih di jendelanya bila yang menunggu lebih dari satu. */
    public static function inspect(): Action
    {
        return Action::make('periksa')
            ->label('Periksa')
            ->extraAttributes(fn (?Borrowing $record): array => TurDemo::tandaPinjaman('aksi-periksa', $record?->id))
            ->extraModalWindowAttributes(fn (?Borrowing $record): array => TurDemo::tandaPinjaman('jendela-periksa', $record?->id))
            ->icon(Heroicon::MagnifyingGlass)
            ->button()
            ->outlined(fn (?Borrowing $record): bool => $record !== null && self::receivedItems($record)->count() > 1)
            ->visible(fn (Borrowing $record): bool => Gate::allows('process', Borrowing::class) && self::receivedItems($record)->isNotEmpty())
            ->modalHeading('Periksa barang')
            ->modalWidth(Width::Large)
            ->stickyModalFooter()
            ->modalContent(fn (Borrowing $record) => view('filament.partials.ringkasan', ['borrowing' => $record, 'unit' => self::onlyReceived($record)]))
            ->fillForm(fn (Borrowing $record): array => [
                'item' => self::onlyReceived($record)?->id,
                'result' => InspectionResult::Passed->value,
                'condition' => self::currentCondition(self::onlyReceived($record)),
            ])
            ->schema([
                Radio::make('item')
                    ->label('Unit yang diperiksa')
                    ->options(fn (Borrowing $record): array => self::unitOptions(self::receivedItems($record)))
                    ->descriptions(fn (Borrowing $record): array => $record->itemNames())
                    ->columns(['default' => 1, 'sm' => 2])
                    ->gridDirection(GridDirection::Row)
                    ->extraAttributes(['class' => 'pikat-pilih-unit'])
                    // Satu unit tidak perlu dipilih. Muncul lagi bila unit itu selesai diperiksa petugas lain saat jendela terbuka,
                    // supaya pemeriksaannya tidak bergeser ke unit yang tersisa.
                    ->visible(fn (Get $get, Borrowing $record): bool => self::onlyReceived($record)?->id !== (int) $get('item'))
                    ->dehydratedWhenHidden()
                    ->required()
                    ->validationMessages(['required' => 'Pilih unit yang diperiksa.', 'in' => 'Unit ini sudah selesai diperiksa. Pilih unit lain.'])
                    ->live()
                    ->afterStateUpdated(fn (Get $get, Set $set, Borrowing $record, $state) => self::isDamaged($get('result'))
                        ? null : $set('condition', self::currentCondition(self::receivedItems($record)->find($state)))),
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
            ->action(function (Action $action, Borrowing $record, array $data, BorrowingWorkflow $workflow): void {
                $item = $record->items->findOrFail($data['item']);
                $result = $data['result'] instanceof InspectionResult ? $data['result'] : InspectionResult::from($data['result']);

                Jalankan::aksi(
                    $action,
                    fn () => $workflow->inspect($item, auth()->user(), $result, ConditionStatus::from($data['condition']), $data['notes'] ?? null),
                    'Pemeriksaan selesai',
                    $result === InspectionResult::Passed
                        ? "{$item->asset->inventory_number} kembali tersedia."
                        : "{$item->asset->inventory_number} masuk perbaikan dan perlu tindak lanjut.",
                );
            })
            ->after(fn (Component $livewire) => $livewire->dispatch(self::REFRESH_EVENT));
    }

    /** Beberapa unit layak dari satu transaksi. */
    public static function inspectMany(): Action
    {
        return Action::make('periksaSekaligus')
            ->label('Periksa sekaligus')
            ->icon(Heroicon::ClipboardDocumentCheck)
            ->button()
            ->visible(fn (Borrowing $record): bool => Gate::allows('process', Borrowing::class) && self::receivedItems($record)->count() > 1)
            ->modalHeading('Periksa sekaligus')
            ->modalDescription('Hanya untuk unit yang layak dengan kondisi yang sama. Unit rusak diperiksa satu per satu lewat Periksa.')
            ->modalWidth(Width::TwoExtraLarge)
            ->stickyModalFooter()
            ->modalContent(fn (Borrowing $record) => view('filament.partials.ringkasan', ['borrowing' => $record]))
            ->fillForm(fn (Borrowing $record): array => ['items' => self::receivedItems($record)->modelKeys()])
            ->schema([
                self::unitChecklist('Unit yang layak', self::receivedItems(...))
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
            ->action(fn (Action $action, Borrowing $record, array $data, BorrowingWorkflow $workflow) => Jalankan::aksi(
                $action,
                fn () => $workflow->inspectMany($record, auth()->user(), $data['items'], ConditionStatus::from($data['condition']), $data['notes'] ?? null),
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
            ->stickyModalFooter()
            ->modalContent(fn (Borrowing $record) => view('filament.partials.ringkasan', ['borrowing' => $record]))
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

    /**
     * Satu bagian lipat per kelompok barang.
     *
     * Hitungan, lencana, dan "Pilihkan" berjalan di browser: isian unitnya sudah ada di sana, jadi mencentang tidak menunggu server.
     *
     * @return array<int, Section>
     */
    private static function unitPickers(Borrowing $record): array
    {
        $choices = app(LoanGroups::class)->choices($record->items);
        $assets = Asset::query()
            ->whereIn('catalog_item_id', array_merge(...array_values($choices)))
            ->with(['location', 'activeAllocations', 'catalogItem'])
            ->orderBy('inventory_number')
            ->get();
        $groups = self::requestedGroups($record);
        $titles = $record->itemNames(forStudent: true);

        return $groups->map(fn (Collection $items, string $key): Section => self::unitPicker(
            $items, $titles[$items->first()->id], $assets->whereIn('catalog_item_id', $choices[$key]), $groups->count() > 1, $key !== $groups->keys()->first(),
        ))->values()->all();
    }

    /**
     * @param  Collection<int, BorrowingItem>  $items  unit yang diminta dari satu kelompok
     * @param  EloquentCollection<int, Asset>  $units  semua unit kelompok itu, termasuk yang tidak bisa dipinjamkan
     * @param  bool  $several  ada kelompok lain di pengajuan ini, jadi daftarnya dipendekkan supaya judul berikutnya terlihat
     */
    private static function unitPicker(Collection $items, string $title, EloquentCollection $units, bool $several, bool $collapsed): Section
    {
        [$ready, $blocked] = $units->partition(fn (Asset $asset): bool => $asset->allocationBlockReason() === null);
        $names = Ringkas::daftarNama($units->pluck('catalogItem'));
        $id = $items->first()->id;
        $wanted = $items->count();
        $first = $ready->take($wanted)->map(fn (Asset $asset): string => (string) $asset->id)->values()->all();

        // Hanya id dan angka yang masuk ke JavaScript, tidak pernah teks dari data.
        [$field, $skip] = ["unit_{$id}", "tanpa_{$id}"];
        $chosen = "(\$get('{$field}') ?? []).length";

        return Section::make($title)
            ->id("kelompok-{$id}")
            ->key("kelompok-{$id}")
            ->compact()
            ->dense()
            ->collapsible()
            ->collapsed($collapsed)
            ->description(new HtmlString(JsContent::make("`Dipilih \${{$chosen}} dari {$wanted} yang diminta`")->toHtml()))
            ->afterHeader([
                ...(($cutoff = $items->map(fn (BorrowingItem $item): ?string => $item->cutoffLabel())->filter()->first()) === null
                    ? [] : [Text::make($cutoff)->badge()->color('warning')->icon(Heroicon::Clock)]),
                Text::make('Belum dipilih')->badge()->color('warning')->icon(Heroicon::ExclamationTriangle)
                    ->visibleJs("{$chosen} === 0 && ! \$get('{$skip}')"),
                Text::make('Tidak diberikan')->badge()->color('gray')->icon(Heroicon::NoSymbol)->visibleJs("!! \$get('{$skip}')"),
            ])
            ->schema([
                Flex::make([
                    Text::make("Bisa dipinjamkan ({$ready->count()})")->color('neutral')->weight(FontWeight::Medium),
                    ...($first === [] ? [] : [Actions::make([
                        Action::make("pilihkan_{$id}")
                            ->label('Pilihkan '.count($first).' unit')
                            ->icon(Heroicon::ClipboardDocumentCheck)
                            ->button()->outlined()
                            ->actionJs("\$set('{$field}', ".Js::from($first)."); \$set('{$skip}', false)"),
                    ])->grow(false)]),
                    Checkbox::make($skip)
                        ->label('Tidak diberikan')
                        // Pesannya di sini, bukan di daftar unit, supaya terlihat tanpa menggulir daftar yang panjang.
                        ->accepted(fn (Get $get): bool => blank($get($field)))
                        ->validationMessages(['accepted' => "{$title} belum dipilih. Pilih unitnya, atau centang Tidak diberikan."])
                        ->afterStateUpdatedJs("if (\$state) \$set('{$field}', [])")
                        ->grow(false),
                ])->verticallyAlignCenter()->from('sm'),
                CheckboxList::make($field)
                    ->label("{$title}, bisa dipinjamkan")
                    ->hiddenLabel()
                    ->options($ready->mapWithKeys(fn (Asset $asset): array => [$asset->id => $asset->inventory_number])->all())
                    ->descriptions($ready->mapWithKeys(fn (Asset $asset): array => [
                        $asset->id => "{$names[$asset->catalog_item_id]}, {$asset->condition_status->getLabel()}, {$asset->location->name}",
                    ])->all())
                    ->columns(['default' => 1, 'lg' => 2])
                    ->gridDirection(GridDirection::Row)
                    ->searchable($ready->count() > 8)
                    ->searchPrompt('Cari nomor, merek, atau model')
                    ->noSearchResultsMessage('Tidak ada unit yang cocok.')
                    ->maxItems($wanted)
                    ->validationMessages([
                        'max' => "Paling banyak {$wanted} unit, sesuai yang diminta.",
                        'in' => 'Ada unit yang baru saja tidak bisa dipinjamkan lagi. Pilih unit lain.',
                    ])
                    ->afterStateUpdatedJs("if ((\$state ?? []).length) \$set('{$skip}', false)")
                    ->extraAttributes(['class' => 'pikat-pilih-unit'.($ready->count() > ($several ? 4 : 6) ? ' is-panjang' : '')]),
                View::make('filament.partials.unit-tertahan')
                    ->visible($blocked->isNotEmpty())
                    ->viewData([
                        'jumlah' => $blocked->count(),
                        'alasan' => $blocked->groupBy(fn (Asset $asset): string => $asset->allocationBlockLabel())
                            ->map(fn (EloquentCollection $same): array => ['jumlah' => $same->count(), 'nomor' => Ringkas::nomor($same->pluck('inventory_number'))])->all(),
                    ]),
            ]);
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

    /**
     * Daftar centang unit di satu transaksi: nomornya sebagai label, nama barangnya sebagai keterangan.
     *
     * @param  Closure(Borrowing|BorrowingItem): EloquentCollection<int, BorrowingItem>  $units
     */
    private static function unitChecklist(string $label, Closure $units): CheckboxList
    {
        return CheckboxList::make('items')
            ->label($label)
            ->options(fn (Borrowing $record): array => self::unitOptions($units($record)))
            ->descriptions(fn (Borrowing $record): array => $record->itemNames())
            ->columns(['default' => 1, 'sm' => 2])
            ->gridDirection(GridDirection::Row)
            ->extraAttributes(['class' => 'pikat-pilih-unit']);
    }

    /** @return EloquentCollection<int, BorrowingItem> unit yang masih dipegang siswa */
    private static function issuedItems(Borrowing $record): EloquentCollection
    {
        return $record->items->where('item_status', BorrowingItemStatus::Issued);
    }

    /** @return EloquentCollection<int, BorrowingItem> unit yang sudah diterima dan belum diperiksa */
    private static function receivedItems(Borrowing $record): EloquentCollection
    {
        return $record->items->whereIn('item_status', BorrowingItemStatus::awaitingInspection());
    }

    /** Unit yang menunggu diperiksa bila tinggal satu. */
    private static function onlyReceived(Borrowing $record): ?BorrowingItem
    {
        $received = self::receivedItems($record);

        return $received->count() === 1 ? $received->first() : null;
    }

    /** Kondisi tercatat sebagai isian awal. Unit yang tercatat rusak dipilih ulang oleh Toolman. */
    private static function currentCondition(?BorrowingItem $item): ?string
    {
        $condition = $item?->asset->condition_status;

        return $condition?->isBorrowable() ? $condition->value : null;
    }

    /**
     * @param  EloquentCollection<int, BorrowingItem>  $items
     * @return array<int, string> [borrowing_item_id => nomor inventaris], urut nomor
     */
    private static function unitOptions(EloquentCollection $items): array
    {
        return $items->mapWithKeys(fn (BorrowingItem $item): array => [$item->id => $item->asset->inventory_number])->sort(SORT_NATURAL)->all();
    }

    private static function isDamaged(mixed $state): bool
    {
        return $state === InspectionResult::Damaged || $state === InspectionResult::Damaged->value;
    }
}
