<?php

namespace App\Filament\Admin\Actions;

use App\Enums\BorrowingItemStatus;
use App\Enums\BorrowingStatus;
use App\Enums\ComponentStatus;
use App\Enums\ConditionStatus;
use App\Enums\DamageCause;
use App\Enums\InspectionResult;
use App\Filament\Support\FotoBarang;
use App\Filament\Support\IsianTenggat;
use App\Filament\Support\Jalankan;
use App\Filament\Support\TurDemo;
use App\Models\Asset;
use App\Models\Borrowing;
use App\Models\BorrowingComponent;
use App\Models\BorrowingItem;
use App\Models\CatalogItem;
use App\Services\BorrowingWorkflow;
use App\Services\ConsumableWorkflow;
use App\Services\FollowUps;
use App\Services\LabelAsetService;
use App\Services\LoanComponents;
use App\Services\LoanGroups;
use App\Support\Ringkas;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\GridDirection;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\TextSize;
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
                IsianTenggat::buat('approved_due_at', __('peminjaman.waktu_kembali_disetujui')),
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
                        ? 'Unit sudah dialokasikan. Serahkan saat peminjam datang mengambil.'
                        : 'Disetujui '.count($allocations)." dari {$record->items->count()} unit yang diminta. Serahkan saat peminjam datang mengambil.",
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
                    ->validationMessages(['required' => 'Alasan penolakan wajib diisi supaya peminjam tahu langkah berikutnya.'])
                    ->helperText('Peminjam akan membaca alasan ini.'),
            ])
            ->modalSubmitActionLabel('Tolak pengajuan')
            ->action(fn (Action $action, Borrowing $record, array $data, BorrowingWorkflow $workflow) => Jalankan::aksi(
                $action,
                fn () => $workflow->reject($record, auth()->user(), $data['reason']),
                'Pengajuan ditolak',
                'Alasannya sudah tercatat dan bisa dibaca peminjam.',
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
            ->schema(fn (Borrowing $record): array => [
                ...($record->isRequest() ? [] : HandoverComponents::checkoutFields($record)),
                Textarea::make('notes')
                    ->label($record->isRequest() ? 'Catatan (opsional)' : 'Catatan kondisi awal (opsional)')
                    ->maxLength(1000)
                    ->rows(2)
                    ->helperText($record->isRequest()
                        ? 'Stok langsung berkurang dan permintaan selesai.'
                        : 'Kondisi setiap unit saat ini ikut tersimpan otomatis.'),
            ])
            ->modalSubmitActionLabel('Serahkan')
            ->action(function (Action $action, Borrowing $record, array $data, BorrowingWorkflow $workflow, ConsumableWorkflow $consumables): void {
                Jalankan::coba(
                    $action,
                    fn () => $record->isRequest()
                        ? $consumables->handover($record, auth()->user(), $data['notes'] ?? null)
                        : $workflow->checkout($record, auth()->user(), $data['notes'] ?? null, HandoverComponents::issued($record, $data)),
                );

                $notifikasi = Notification::make()
                    ->title('Barang diserahkan')
                    ->body($record->isRequest() ? 'Stok sudah dikurangi, permintaan selesai.' : 'Status sekarang: Sedang dipinjam.')
                    ->success();

                if (Gate::allows('printReceipt', Borrowing::class)) {
                    $notifikasi->actions([
                        Action::make('cetakStrukNotifikasi')
                            ->label('Cetak struk')
                            ->url(route('admin.peminjaman.struk', $record), shouldOpenInNewTab: true),
                    ]);
                }

                $notifikasi->send();
            });
    }

    /** Status transaksi yang sudah memiliki bukti peminjaman/permintaan layak cetak. */
    public static function canPrintReceipt(?Borrowing $record): bool
    {
        return $record !== null && in_array($record->status, [
            BorrowingStatus::Approved,
            BorrowingStatus::Active,
            BorrowingStatus::ReturnReceived,
            BorrowingStatus::InspectionPending,
            BorrowingStatus::FollowUp,
            BorrowingStatus::Completed,
        ], true);
    }

    /** Tombol sekunder untuk membuka halaman cetak struk peminjaman di tab baru. */
    public static function receipt(string $name = 'cetakStruk', string $label = 'Cetak struk'): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon(Heroicon::OutlinedPrinter)
            ->color('gray')
            ->button()
            ->outlined()
            ->visible(fn (?Borrowing $record): bool => self::canPrintReceipt($record) && Gate::allows('printReceipt', Borrowing::class))
            ->url(fn (Borrowing $record): string => route('admin.peminjaman.struk', $record), shouldOpenInNewTab: true);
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
            ->schema(fn (Borrowing $record): array => HandoverComponents::receiveFields($record))
            ->modalSubmitActionLabel('Terima kembali')
            ->action(function (Action $action, Borrowing $record, array $data, BorrowingWorkflow $workflow): void {
                $received = HandoverComponents::received($record, $data);

                Jalankan::aksi(
                    $action,
                    fn () => $workflow->receive($record, auth()->user(), $received['items'], $received['components'], $received['notes']),
                    'Barang diterima',
                    collect($received['components'])->contains(fn (array $result): bool => $result['status'] !== ComponentStatus::Matched->value)
                        ? 'Ada kelengkapan yang belum selesai. Unitnya baru bisa diperiksa setelah diselesaikan lewat Kelengkapan.'
                        : 'Unit belum tersedia sampai pemeriksaan selesai.',
                );
            });
    }

    /** Menyelesaikan kelengkapan yang belum kembali atau rusak, supaya unitnya bisa diperiksa. */
    public static function components(): Action
    {
        return Action::make('kelengkapan')
            ->label('Kelengkapan')
            ->icon(Heroicon::PuzzlePiece)
            ->button()
            ->outlined(fn (?Borrowing $record): bool => $record !== null && self::readyItems($record)->isNotEmpty())
            ->visible(fn (Borrowing $record): bool => Gate::allows('process', Borrowing::class) && self::heldComponents($record)->isNotEmpty())
            ->modalHeading('Selesaikan kelengkapan')
            ->modalWidth(Width::TwoExtraLarge)
            ->stickyModalFooter()
            ->modalContent(fn (Borrowing $record) => view('filament.partials.ringkasan', ['borrowing' => $record]))
            ->schema([
                CheckboxList::make('components')
                    ->label('Kelengkapan yang diselesaikan')
                    ->options(fn (Borrowing $record): array => self::heldComponents($record)->all())
                    ->descriptions(fn (Borrowing $record): array => $record->items->flatMap->components->pluck('notes', 'id')->filter()->all())
                    ->default(fn (Borrowing $record): array => self::heldComponents($record)->count() === 1 ? self::heldComponents($record)->keys()->all() : [])
                    ->required()
                    ->validationMessages(['required' => 'Pilih minimal satu kelengkapan.', 'in' => 'Ada kelengkapan yang sudah diselesaikan. Tutup jendela ini, lalu buka lagi.'])
                    ->extraAttributes(['class' => 'pikat-pilih-kelengkapan'])
                    ->live()
                    ->afterStateUpdated(function (Get $get, Set $set, Borrowing $record, ?array $state, ?array $old): void {
                        // Catatan yang sudah diubah Toolman tidak ditimpa.
                        if (blank($get('damage_notes')) || $get('damage_notes') === self::damageNotes($record, $old ?? [])) {
                            $set('damage_notes', self::damageNotes($record, $state ?? []));
                        }

                        if ($get('hasil') === 'rusak' && ! self::allDamaged($record, $state ?? [])) {
                            $set('hasil', null);
                        }
                    }),
                Radio::make('hasil')
                    ->label('Penyelesaian')
                    ->options(fn (Get $get, Borrowing $record): array => [
                        'susulan' => 'Terima susulan',
                        'tutup' => 'Tutup tanpa kelengkapan',
                        ...(self::allDamaged($record, $get('components') ?? []) ? ['rusak' => 'Rusak, laporkan ke Kaprog'] : []),
                    ])
                    ->descriptions([
                        'susulan' => 'Kelengkapannya sudah ada di Toolman, lengkap dan baik.',
                        'tutup' => 'Unit dicatat tanpa kelengkapan ini. Peminjam berikutnya tidak menanggungnya, dan tidak ada denda.',
                        'rusak' => 'Unitnya langsung tercatat rusak dan masuk perbaikan. Kelengkapannya tidak lagi menjadi tanggungan peminjam.',
                    ])
                    ->required()
                    ->validationMessages(['required' => 'Pilih penyelesaiannya.', 'in' => 'Pilih penyelesaiannya.']),
                Textarea::make('reason')
                    ->label('Alasan ditutup')
                    ->visibleJs("\$get('hasil') === 'tutup'")
                    ->markAsRequired()
                    // Bukan required(): atribut HTML-nya menahan simpan saat isian ini disembunyikan lagi.
                    ->rule('required', fn (Get $get): bool => $get('hasil') === 'tutup')
                    ->validationMessages(['required' => 'Alasan menutup tanpa kelengkapan wajib diisi.'])
                    ->maxLength(1000)
                    ->rows(2),
                Group::make([
                    Radio::make('cause')
                        ->label('Dugaan penyebab')
                        ->options(collect(DamageCause::cases())->mapWithKeys(fn (DamageCause $cause): array => [$cause->value => $cause->getLabel()])->all())
                        ->markAsRequired()
                        ->rule('required', fn (Get $get): bool => $get('hasil') === 'rusak')
                        ->validationMessages(['required' => 'Pilih dugaan penyebabnya.']),
                    Textarea::make('statement')
                        ->label('Keterangan peminjam (opsional)')
                        ->helperText('Dugaan penyebab dan keterangan ini dibaca Toolman, Kaprog, dan Admin. Peminjam tidak melihatnya.')
                        ->maxLength(1000)
                        ->rows(2),
                    Textarea::make('damage_notes')
                        ->label('Catatan kerusakan')
                        ->default(fn (Borrowing $record): ?string => self::heldComponents($record)->count() === 1 ? self::damageNotes($record, self::heldComponents($record)->keys()->all()) : null)
                        ->markAsRequired()
                        ->rule('required', fn (Get $get): bool => $get('hasil') === 'rusak')
                        ->validationMessages(['required' => 'Catatan kerusakan wajib diisi.'])
                        ->maxLength(1000)
                        ->rows(3),
                    self::damagePhotos(),
                ])->visibleJs("\$get('hasil') === 'rusak'"),
            ])
            ->modalSubmitActionLabel('Selesaikan')
            ->action(function (Action $action, Borrowing $record, array $data, LoanComponents $components, BorrowingWorkflow $workflow): void {
                Jalankan::aksi(
                    $action,
                    fn () => match ($data['hasil']) {
                        'rusak' => $workflow->reportDamage($record, auth()->user(), $data['components'], DamageCause::tryFrom((string) ($data['cause'] ?? '')), $data['damage_notes'] ?? null, $data['statement'] ?? null, array_values($data['photos'] ?? [])),
                        'tutup' => $components->close($record, auth()->user(), $data['components'], $data['reason'] ?? null),
                        default => $components->receiveLate($record, auth()->user(), $data['components']),
                    },
                    ['rusak' => 'Dilaporkan ke Kaprog', 'tutup' => 'Kelengkapan ditutup'][$data['hasil']] ?? 'Kelengkapan diterima',
                    $data['hasil'] === 'rusak' ? 'Unitnya masuk perbaikan. Kasusnya ada di menu Tindak lanjut.' : 'Unit yang kelengkapannya sudah selesai bisa diperiksa.',
                );
                FotoBarang::buangSementara($data['photos'] ?? null);
            })
            ->after(fn (Component $livewire) => $livewire->dispatch(self::REFRESH_EVENT));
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
            ->outlined(fn (?Borrowing $record): bool => $record !== null && self::readyItems($record)->count() > 1)
            ->visible(fn (Borrowing $record): bool => Gate::allows('process', Borrowing::class) && self::readyItems($record)->isNotEmpty())
            ->modalHeading('Periksa barang')
            ->modalWidth(Width::Large)
            ->stickyModalFooter()
            ->modalContent(fn (Borrowing $record) => view('filament.partials.ringkasan', ['borrowing' => $record, 'unit' => self::onlyReady($record)]))
            ->fillForm(function (Borrowing $record, array $arguments = []): array {
                $dipilih = isset($arguments['item_id'])
                    ? self::readyItems($record)->find((int) $arguments['item_id'])
                    : null;
                $unit = $dipilih ?? self::onlyReady($record);
                $catatan = $unit?->returnInspection?->notes;

                return [
                    'item' => $unit?->id,
                    'result' => InspectionResult::Passed->value,
                    'condition' => self::currentCondition($unit),
                    'notes' => $catatan,
                    'tampil_catatan' => filled($catatan),
                    'aksi_label' => 'biarkan',
                ];
            })
            ->schema([
                self::heldNotice(),
                Radio::make('item')
                    ->label('Unit yang diperiksa')
                    ->options(fn (Borrowing $record): array => self::unitOptions(self::readyItems($record)))
                    ->descriptions(fn (Borrowing $record): array => self::unitDescriptions($record))
                    ->columns(['default' => 1, 'sm' => 2])
                    ->gridDirection(GridDirection::Row)
                    ->extraAttributes(['class' => 'pikat-pilih-unit'])
                    // Satu unit tidak perlu dipilih. Muncul lagi bila unit itu selesai diperiksa petugas lain saat jendela terbuka,
                    // supaya pemeriksaannya tidak bergeser ke unit yang tersisa.
                    ->visible(fn (Get $get, Borrowing $record): bool => self::onlyReady($record)?->id !== (int) $get('item'))
                    ->dehydratedWhenHidden()
                    ->required()
                    ->validationMessages(['required' => 'Pilih unit yang diperiksa.', 'in' => 'Unit ini sudah selesai diperiksa. Pilih unit lain.'])
                    ->live()
                    ->afterStateUpdated(function (Get $get, Set $set, Borrowing $record, $state): void {
                        $item = self::readyItems($record)->find($state);

                        if (! self::isDamaged($get('result'))) {
                            $set('condition', self::currentCondition($item));
                        }

                        // Catatan yang sudah diketik tidak ditimpa.
                        if (blank($get('notes')) || self::readyItems($record)->contains(fn (BorrowingItem $other): bool => $other->returnInspection?->notes === $get('notes'))) {
                            $catatanUnit = $item?->returnInspection?->notes;
                            $set('notes', $catatanUnit);
                            $set('tampil_catatan', filled($catatanUnit));
                        }

                        $set('aksi_label', 'biarkan');
                    }),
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
                ...self::inspectionNotesFields(allowDamaged: true, rows: 3),
                // Tetap ikut terkirim saat disembunyikan lagi, supaya berkas sementaranya bisa dibuang.
                self::damagePhotos()->visible(fn (Get $get): bool => self::isDamaged($get('result')))->dehydratedWhenHidden(),
                Radio::make('aksi_label')
                    ->label('Label QR aset')
                    ->options([
                        'biarkan' => 'Biarkan',
                        'antre' => 'Masuk antrean cetak label',
                        'tempel' => 'Stiker QR sudah ditempel sekarang',
                    ])
                    ->default('biarkan')
                    ->helperText(fn (Get $get, Borrowing $record): string => $record->items->find($get('item'))?->asset?->isLabelQueued()
                        ? 'Unit ini sudah masuk antrean cetak label.'
                        : 'Opsional. Biarkan bila belum perlu melabeli unit ini sekarang.')
                    ->visible(function (Get $get, Borrowing $record): bool {
                        $item = $record->items->find($get('item'));

                        return $item !== null && $item->asset !== null && ! $item->asset->isLabeled();
                    }),
            ])
            ->modalSubmitActionLabel('Selesai periksa')
            ->action(function (Action $action, Borrowing $record, array $data, BorrowingWorkflow $workflow, LabelAsetService $labels): void {
                $item = $record->items->findOrFail($data['item']);
                $result = $data['result'] instanceof InspectionResult ? $data['result'] : InspectionResult::from($data['result']);
                $aksiLabel = $data['aksi_label'] ?? 'biarkan';

                Jalankan::coba(
                    $action,
                    fn () => $workflow->inspect($item, auth()->user(), $result, ConditionStatus::from($data['condition']), $data['notes'] ?? null, $result === InspectionResult::Damaged ? array_values($data['photos'] ?? []) : []),
                );

                $catatanLabel = '';

                if (! $item->asset->isLabeled() && $aksiLabel === 'antre') {
                    $labels->masukkanAntrean($item->asset, auth()->user());
                    $catatanLabel = ' Unit masuk antrean cetak label.';
                } elseif (! $item->asset->isLabeled() && $aksiLabel === 'tempel') {
                    $labels->tandaiTerpasang($item->asset, auth()->user());
                    $catatanLabel = ' Label QR ditandai sudah terpasang.';
                }

                Notification::make()
                    ->title('Pemeriksaan selesai')
                    ->body(($result === InspectionResult::Passed
                        ? "{$item->asset->inventory_number} kembali tersedia."
                        : "{$item->asset->inventory_number} masuk perbaikan dan perlu tindak lanjut.").$catatanLabel)
                    ->success()
                    ->send();
                FotoBarang::buangSementara($data['photos'] ?? null);
            })
            ->after(fn (Component $livewire) => $livewire->dispatch(self::REFRESH_EVENT));
    }

    private static function damagePhotos(): FileUpload
    {
        return FotoBarang::isian('photos', 'Foto kerusakan (opsional)')->multiple()->maxFiles(FollowUps::MAX_PHOTOS)
            ->helperText('Foto barangnya saja, jangan wajah orang. Paling banyak '.FollowUps::MAX_PHOTOS.' foto, masing-masing maksimal 5 MB.')
            // Kunci "max" dipakai untuk jumlah dan ukuran sekaligus.
            ->validationMessages(['max' => 'Paling banyak '.FollowUps::MAX_PHOTOS.' foto, masing-masing maksimal 5 MB.']);
    }

    /** Beberapa unit layak dari satu transaksi. */
    public static function inspectMany(): Action
    {
        return Action::make('periksaSekaligus')
            ->label('Periksa sekaligus')
            ->icon(Heroicon::ClipboardDocumentCheck)
            ->button()
            ->visible(fn (Borrowing $record): bool => Gate::allows('process', Borrowing::class) && self::readyItems($record)->count() > 1)
            ->modalHeading('Periksa sekaligus')
            ->modalDescription('Hanya untuk unit yang layak dengan kondisi yang sama. Unit rusak diperiksa satu per satu lewat Periksa.')
            ->modalWidth(Width::TwoExtraLarge)
            ->stickyModalFooter()
            ->modalContent(fn (Borrowing $record) => view('filament.partials.ringkasan', ['borrowing' => $record]))
            // Unit yang diterima dengan catatan tidak ikut tercentang, supaya kerusakannya tidak terlewat.
            ->fillForm(fn (Borrowing $record): array => [
                'items' => self::readyItems($record)->filter(fn (BorrowingItem $item): bool => blank($item->returnInspection?->notes))->modelKeys(),
                'tampil_catatan' => false,
            ])
            ->schema([
                self::heldNotice(),
                self::unitChecklist('Unit yang layak', self::readyItems(...))
                    ->required()
                    ->validationMessages(['required' => 'Pilih minimal satu unit yang diperiksa.'])
                    ->helperText('Hapus centang pada unit yang rusak atau kondisinya berbeda. Unit yang diterima dengan catatan tidak tercentang dari awal.'),
                Radio::make('condition')
                    ->label('Kondisi fisik sekarang')
                    ->options(collect([ConditionStatus::Good, ConditionStatus::Fair])
                        ->mapWithKeys(fn (ConditionStatus $condition) => [$condition->value => $condition->getLabel()])->all())
                    ->required()
                    ->validationMessages(['required' => 'Pilih kondisinya.']),
                ...self::inspectionNotesFields(allowDamaged: false, rows: 2),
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
                $record->refresh()->load(['user', 'approver', 'items.catalogItem', 'items.asset', 'items.returnInspection', 'items.components', 'items.followUp.resolver', 'items.followUp.asset']);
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
     * Satu kartu lipat per kelompok barang di modal Tinjau pengajuan.
     *
     * Proyeksi sisa stok, badge kuota, dan "Pilihkan" berjalan instan di browser via Alpine $get/$set.
     *
     * @return array<int, Section|View>
     */
    private static function unitPickers(Borrowing $record): array
    {
        $record->loadMissing(['items.catalogItem.coverPhoto', 'items.catalogItem.type']);

        $choices = app(LoanGroups::class)->choices($record->items, $record->user);
        $assets = Asset::query()
            ->whereIn('catalog_item_id', array_merge(...array_values($choices)))
            // Unit khusus guru tidak ditawarkan untuk pengajuan siswa. approve() juga menolaknya.
            ->openTo($record->user)
            ->with(['location', 'activeAllocations', 'catalogItem'])
            ->orderBy('inventory_number')
            ->get();
        $groups = self::requestedGroups($record);
        $titles = $record->itemNames(forStudent: true);

        $kartu = $groups->map(function (Collection $items, string $key) use ($assets, $choices, $groups, $titles): Section {
            $id = $items->first()->id;
            $units = $assets->whereIn('catalog_item_id', $choices[$key]);
            [$ready, $blocked] = $units->partition(fn (Asset $asset): bool => $asset->allocationBlockReason() === null);

            return self::unitPicker(
                $items,
                $titles[$id],
                $units,
                $ready,
                $blocked,
                $groups->count() > 1,
                $key !== $groups->keys()->first(),
            );
        })->values()->all();

        return [
            View::make('filament.partials.tinjau-qr-bar')
                ->visible(fn (): bool => Gate::allows('manageLabels', Asset::class)),
            ...$kartu,
        ];
    }

    /**
     * @param  Collection<int, BorrowingItem>  $items  unit yang diminta dari satu kelompok
     * @param  EloquentCollection<int, Asset>  $units  unit kelompok itu yang terbuka untuk peminjamnya, termasuk yang tidak bisa dipinjamkan
     * @param  EloquentCollection<int, Asset>  $ready  unit layak yang siap dialokasikan
     * @param  EloquentCollection<int, Asset>  $blocked  unit tidak layak beserta alasannya
     * @param  bool  $several  ada kelompok lain di pengajuan ini, jadi daftarnya dipendekkan supaya judul berikutnya terlihat
     */
    private static function unitPicker(
        Collection $items,
        string $title,
        EloquentCollection $units,
        EloquentCollection $ready,
        EloquentCollection $blocked,
        bool $several,
        bool $collapsed,
    ): Section {
        $names = Ringkas::daftarNama($units->pluck('catalogItem'));
        $firstItem = $items->first();
        $id = $firstItem->id;
        $wanted = $items->count();
        $first = $ready->take($wanted)->map(fn (Asset $asset): string => (string) $asset->id)->values()->all();
        $cutoff = $items->map(fn (BorrowingItem $item): ?string => $item->cutoffLabel())->filter()->first();
        $coverPhoto = $items->map(fn (BorrowingItem $item) => $item->catalogItem?->coverPhoto)->filter()->first();
        $thumb = FotoBarang::url($coverPhoto, $firstItem->kelompok_snapshot ?? $firstItem->catalogItem ?? $title);

        // Hanya id dan angka yang masuk ke JavaScript, tidak pernah teks dari data.
        [$field, $skip] = ["unit_{$id}", "tanpa_{$id}"];

        return Section::make()
            ->heading(fn (Get $get): HtmlString => new HtmlString(view('filament.partials.tinjau-kepala', [
                'thumb' => $thumb,
                'judul' => $title,
                'field' => $field,
                'skip' => $skip,
                'siap' => $ready->count(),
                'dipilih' => (bool) $get($skip) ? 0 : count($get($field) ?? []),
                'batasJam' => $cutoff,
            ])->render()))
            ->id("kelompok-{$id}")
            ->key("kelompok-{$id}")
            ->compact()
            ->dense()
            ->collapsible()
            ->collapsed($collapsed)
            ->extraAttributes([
                'class' => 'pikat-tinjau-kartu',
                'data-pikat-tinjau-field' => $field,
                'data-pikat-tinjau-skip' => $skip,
                'data-pikat-tinjau-kuota' => (string) $wanted,
            ])
            ->afterHeader([
                View::make('filament.partials.tinjau-kuota')
                    ->viewData(fn (Get $get): array => [
                        'field' => $field,
                        'skip' => $skip,
                        'diminta' => $wanted,
                        'dipilih' => (bool) $get($skip) ? 0 : count($get($field) ?? []),
                        'dilewati' => (bool) $get($skip),
                    ]),
            ])
            ->schema([
                Flex::make([
                    ...($first === [] ? [] : [Actions::make([
                        Action::make("pilihkan_{$id}")
                            ->label('Pilihkan '.count($first).' unit')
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
                        // Nama hanya bila mereknya campur, kondisi hanya bila bukan Baik.
                        $asset->id => implode(', ', array_filter([
                            count($names) > 1 ? $names[$asset->catalog_item_id] : null,
                            $asset->condition_status === ConditionStatus::Good ? null : $asset->condition_status->getLabel(),
                            $asset->location->name,
                        ])),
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

    /** @return array<int, Group> */
    private static function quantityInputs(Borrowing $record): array
    {
        $catalog = self::catalogStock($record);
        $limits = self::quantityLimits($record);

        return $record->items->map(function (BorrowingItem $item) use ($catalog, $limits): Group {
            $barang = $catalog[$item->catalog_item_id];
            $tersedia = $barang->availableStock();
            $batas = $limits[$item->id];
            $field = "jumlah_{$item->id}";

            return Group::make([
                TextInput::make($field)
                    ->label("Jumlah {$barang->name} yang diberikan")
                    ->numeric()->integer()->minValue(0)->maxValue($batas)->required()
                    ->suffix($item->unit_snapshot)
                    ->extraInputAttributes(['inputmode' => 'numeric'])
                    ->validationMessages(['max' => 'Paling banyak '.$item->quantityText($batas).'.', 'min' => 'Paling sedikit 0.']),
                View::make('filament.partials.isian-jumlah-stok')
                    ->viewData(fn (Get $get): array => [
                        'field' => $field,
                        'nama' => $barang->name,
                        'tersedia' => $tersedia,
                        'batas' => $batas,
                        'min' => 0,
                        'satuan' => $item->unit_snapshot,
                        'kemasan' => $item->unit_note_snapshot,
                        'diminta' => (int) $item->quantity_requested,
                        'maksPerPermintaan' => $barang->max_per_request,
                        'ambangMenipis' => $barang->low_stock_threshold,
                        'nilaiAwal' => $get($field),
                    ]),
            ])->extraAttributes(['class' => 'pikat-bahan-grup']);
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
            ->descriptions(fn (Borrowing $record): array => self::unitDescriptions($record))
            ->columns(['default' => 1, 'sm' => 2])
            ->gridDirection(GridDirection::Row)
            ->extraAttributes(['class' => 'pikat-pilih-unit']);
    }

    /** @return EloquentCollection<int, BorrowingItem> unit yang sudah diterima, belum diperiksa, dan kelengkapannya beres */
    private static function readyItems(Borrowing $record): EloquentCollection
    {
        return $record->items->whereIn('item_status', BorrowingItemStatus::awaitingInspection())
            ->reject(fn (BorrowingItem $item): bool => $item->hasUnresolvedComponents());
    }

    /** @return Collection<int, string> [borrowing_component_id => "PIKAT-PERA-063: Adaptor belum kembali"] */
    private static function heldComponents(Borrowing $record): Collection
    {
        return $record->items->toBase()->flatMap(fn (BorrowingItem $item): Collection => $item->components->toBase()
            ->filter(fn (BorrowingComponent $component): bool => $component->isUnresolved())
            ->map(fn (BorrowingComponent $component): array => ['id' => $component->id, 'label' => "{$item->asset->inventory_number}: {$component->problem()}"]))
            ->pluck('label', 'id');
    }

    /** @param  array<int, int|string>  $ids */
    private static function allDamaged(Borrowing $record, array $ids): bool
    {
        $chosen = $record->items->flatMap->components->whereIn('id', $ids);

        return $chosen->isNotEmpty() && $chosen->every('verification_status', ComponentStatus::Damaged);
    }

    /**
     * "Unit remote: Pin patah. Saat diterima: Casing tergores." Isi awal laporan rusak, supaya tidak ditulis dua kali.
     *
     * @param  array<int, int|string>  $ids
     */
    private static function damageNotes(Borrowing $record, array $ids): ?string
    {
        $items = $record->items->filter(fn (BorrowingItem $item): bool => $item->components->whereIn('id', $ids)->isNotEmpty());

        return implode(' ', array_map(fn (string $note): string => rtrim($note, '. ').'.', [
            ...$items->flatMap->components->whereIn('id', $ids)->filter(fn (BorrowingComponent $part): bool => filled($part->notes))
                ->map(fn (BorrowingComponent $part): string => "{$part->component_name_snapshot}: {$part->notes}")->values()->all(),
            ...$items->map(fn (BorrowingItem $item): ?string => $item->returnInspection?->notes)->filter()->map(fn (string $note): string => "Saat diterima: {$note}")->values()->all(),
        ])) ?: null;
    }

    /** Unit yang belum bisa diperiksa, disebut di jendela Periksa. */
    private static function heldNotice(): View
    {
        return View::make('filament.partials.kelengkapan-tertahan')
            ->visible(fn (Borrowing $record): bool => self::heldComponents($record)->isNotEmpty())
            ->viewData(fn (Borrowing $record): array => ['tertahan' => self::heldComponents($record)->values()->all()]);
    }

    /** @return array<int, string> [borrowing_item_id => nama dan catatan saat diterima] */
    private static function unitDescriptions(Borrowing $record): array
    {
        $names = $record->itemNames();

        return $record->items->mapWithKeys(fn (BorrowingItem $item): array => [
            $item->id => $names[$item->id].(filled($item->returnInspection?->notes) ? ". Saat diterima: {$item->returnInspection->notes}" : ''),
        ])->all();
    }

    /** Unit yang menunggu diperiksa bila tinggal satu. */
    private static function onlyReady(Borrowing $record): ?BorrowingItem
    {
        $received = self::readyItems($record);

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
    public static function unitOptions(EloquentCollection $items): array
    {
        return $items->mapWithKeys(fn (BorrowingItem $item): array => [$item->id => $item->asset->inventory_number])->sort(SORT_NATURAL)->all();
    }

    private static function isDamaged(mixed $state): bool
    {
        return $state === InspectionResult::Damaged || $state === InspectionResult::Damaged->value;
    }

    private static function notesOpen(Get $get, bool $allowDamaged = true): bool
    {
        return (bool) $get('tampil_catatan')
            || ($allowDamaged && self::isDamaged($get('result')))
            || filled($get('notes'));
    }

    /**
     * Pola ringkas "Tambah catatan" rata kiri di modal Periksa barang & Periksa sekaligus, selaras dengan Terima kembali.
     *
     * @return list<\Filament\Schemas\Components\Component>
     */
    private static function inspectionNotesFields(bool $allowDamaged, int $rows): array
    {
        return [
            Hidden::make('tampil_catatan')
                ->default(false)
                ->dehydrated(false),
            Group::make([
                Text::make('Catatan (opsional)')
                    ->weight(FontWeight::Medium)
                    ->size(TextSize::Small)
                    ->extraAttributes(['class' => 'pikat-catatan-label']),
                Actions::make([
                    Action::make('tambahCatatan')
                        ->label('Tambah catatan')
                        ->button()
                        ->color('gray')
                        ->size(Size::Small)
                        ->action(fn (Set $set) => $set('tampil_catatan', true)),
                ])
                    ->key('catatan_periksa')
                    ->alignStart(),
            ])
                ->extraAttributes(['class' => 'pikat-catatan-ringkas'])
                ->visible(fn (Get $get): bool => ! self::notesOpen($get, $allowDamaged)),
            Textarea::make('notes')
                ->label(fn (Get $get): string => $allowDamaged && self::isDamaged($get('result')) ? 'Catatan kerusakan' : 'Catatan (opsional)')
                ->required(fn (Get $get): bool => $allowDamaged && self::isDamaged($get('result')))
                ->visible(fn (Get $get): bool => self::notesOpen($get, $allowDamaged))
                ->dehydratedWhenHidden()
                ->hintAction(
                    Action::make('tutupCatatan')
                        ->label('Tutup catatan')
                        ->color('gray')
                        ->visible(fn (Get $get): bool => ! ($allowDamaged && self::isDamaged($get('result'))))
                        ->action(function (Set $set): void {
                            $set('notes', null);
                            $set('tampil_catatan', false);
                        }),
                )
                ->helperText($allowDamaged
                    ? fn (Get $get, Borrowing $record): ?string => filled($record->items->find($get('item'))?->returnInspection?->notes)
                        ? 'Catatan saat barang diterima sudah terisi di sini. Boleh dilengkapi.' : null
                    : null)
                ->maxLength(1000)
                ->rows($rows),
        ];
    }
}
