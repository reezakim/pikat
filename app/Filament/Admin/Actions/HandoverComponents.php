<?php

namespace App\Filament\Admin\Actions;

use App\Enums\BorrowingItemStatus;
use App\Enums\ComponentStatus;
use App\Models\Borrowing;
use App\Models\BorrowingComponent;
use App\Models\BorrowingItem;
use App\Services\LoanComponents;
use App\Support\Kelengkapan;
use App\Support\Kunci;
use App\Support\Ringkas;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\GridDirection;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Isian kelengkapan di jendela Serahkan dan Terima kembali, dan pembacaan hasilnya. Aturannya ada di LoanComponents.
 *
 * Tiap unit disebut sekali: unit dengan kelengkapan punya bagiannya sendiri, unit lain diringkas di satu daftar.
 */
class HandoverComponents
{
    /** @return array<int, Component> */
    public static function checkoutFields(Borrowing $record): array
    {
        $items = self::items($record, BorrowingItemStatus::Approved);
        $names = $record->itemNames();
        $defaults = app(LoanComponents::class)->defaults($items);
        [$listed, $plain] = $items->partition(fn (BorrowingItem $item): bool => $defaults[$item->id] !== []);

        return [
            ...($plain->isEmpty() ? [] : [View::make('filament.partials.daftar-unit')->viewData(['baris' => self::plainLines($plain, $names)])]),
            ...$listed->map(fn (BorrowingItem $item): Section => Section::make($item->asset->inventory_number)
                ->description($names[$item->id])
                ->compact()
                ->extraAttributes(['class' => 'pikat-unit'])
                ->columns(['default' => 2, 'sm' => 3])
                ->schema(array_map(fn (array $part): TextInput => TextInput::make(self::partField($item, $part['nama']))
                    ->label($part['nama'])
                    ->numeric()->integer()->minValue(0)->maxValue($part['jumlah'])->required()
                    ->default($part['bawaan'])
                    ->suffix("dari {$part['jumlah']}")
                    ->helperText($part['catatan'])
                    ->validationMessages(['max' => "Paling banyak {$part['jumlah']}, sesuai Katalog.", 'min' => 'Paling sedikit 0.']), $defaults[$item->id])))->values()->all(),
            Repeater::make('tambahan')
                ->label('Kelengkapan lain yang ikut diserahkan (opsional)')
                ->helperText('Misal kabel power. Dicek lagi saat barang kembali.')
                ->schema([
                    self::unitSelect($items),
                    TextInput::make('nama')->label('Nama')->required()->maxLength(100),
                    TextInput::make('jumlah')->label('Jumlah per unit')->numeric()->integer()->minValue(1)->maxValue(Kelengkapan::MAKS_JUMLAH)->default(1)->required(),
                ])
                ->columns(['default' => 1, 'sm' => 3])
                ->defaultItems(0)->reorderable(false)
                ->addActionLabel('Tambah kelengkapan')
                ->addActionAlignment(Alignment::Start),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, list<array{nama: string, jumlah: mixed}>> untuk BorrowingWorkflow::checkout()
     */
    public static function issued(Borrowing $record, array $data): array
    {
        return self::items($record, BorrowingItemStatus::Approved)->mapWithKeys(fn (BorrowingItem $item): array => [$item->id => [
            // Yang baru ditambahkan ke Katalog selagi jendela terbuka tidak punya isian, jadi dianggap tidak ikut diserahkan.
            ...array_map(fn (array $part): array => ['nama' => $part['nama'], 'jumlah' => $data[self::partField($item, $part['nama'])] ?? 0], $item->catalogItem->kelengkapan ?? []),
            ...collect($data['tambahan'] ?? [])->filter(fn (array $row): bool => in_array($item->id, array_map('intval', $row['unit'] ?? []), true))
                ->map(fn (array $row): array => ['nama' => $row['nama'], 'jumlah' => $row['jumlah']])->values()->all(),
        ]])->all();
    }

    /** @return array<int, Component> */
    public static function receiveFields(Borrowing $record): array
    {
        $items = self::items($record, BorrowingItemStatus::Issued);
        $names = $record->itemNames();
        [$listed, $plain] = $items->partition(fn (BorrowingItem $item): bool => self::parts($item)->isNotEmpty());

        return [
            ...($plain->isEmpty() ? [] : [CheckboxList::make('items')
                ->label('Unit yang diterima sekarang')
                ->options(BorrowingActions::unitOptions($plain))
                ->descriptions($names)
                ->default($plain->modelKeys())
                ->columns(['default' => 1, 'sm' => 2])
                ->gridDirection(GridDirection::Row)
                ->extraAttributes(['class' => 'pikat-pilih-unit'])
                // Bila ada unit lain dengan kelengkapan, "minimal satu unit" dinilai saat disimpan.
                ->required($listed->isEmpty())
                ->validationMessages(['required' => 'Pilih minimal satu unit yang diterima.'])
                ->helperText('Hapus centang pada unit yang belum dikembalikan.')]),
            ...$listed->map(fn (BorrowingItem $item): Section => self::receivedUnit($item, $names[$item->id]))->values()->all(),
            Repeater::make('kondisi')
                ->label('Catatan kondisi unit (opsional)')
                ->helperText('Tulis kerusakan yang sudah terlihat sekarang. Catatannya tampil di jendela Periksa.')
                ->schema([
                    self::unitSelect($items),
                    Textarea::make('catatan')->label('Catatan')->required()->maxLength(1000)->rows(2),
                ])
                ->columns(['default' => 1, 'sm' => 2])
                ->defaultItems(0)->reorderable(false)
                ->addActionLabel('Tambah catatan')
                ->addActionAlignment(Alignment::Start),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{items: list<int>, components: array<int, array{status: ?string, kembali: mixed, catatan: ?string}>, notes: array<int, string>} untuk BorrowingWorkflow::receive()
     */
    public static function received(Borrowing $record, array $data): array
    {
        $listed = self::items($record, BorrowingItemStatus::Issued)->filter(fn (BorrowingItem $item): bool => (bool) ($data["terima_{$item->id}"] ?? false));
        $notes = [];

        foreach ($data['kondisi'] ?? [] as $row) {
            foreach ($row['unit'] ?? [] as $id) {
                $notes[(int) $id] = implode('. ', array_filter([$notes[(int) $id] ?? null, trim((string) $row['catatan'])]));
            }
        }

        return [
            'items' => array_map('intval', [...($data['items'] ?? []), ...$listed->modelKeys()]),
            'components' => $listed->toBase()->flatMap(self::parts(...))->mapWithKeys(fn (BorrowingComponent $part): array => [$part->id => [
                'status' => ($data["lengkap_{$part->id}"] ?? false) ? ComponentStatus::Matched->value : ($data["alasan_{$part->id}"] ?? null),
                'kembali' => $data["kembali_{$part->id}"] ?? 0,
                'catatan' => $data["catatan_{$part->id}"] ?? null,
            ]])->all(),
            'notes' => $notes,
        ];
    }

    /** Satu unit beserta kelengkapannya. Semuanya kosong dari awal, supaya benar-benar dicek. */
    private static function receivedUnit(BorrowingItem $item, string $name): Section
    {
        $parts = self::parts($item);
        // Hanya id dan angka yang masuk ke JavaScript, tidak pernah teks dari data.
        $all = $parts->map(fn (BorrowingComponent $part): string => "\$set('lengkap_{$part->id}', true)")->implode('; ');

        return Section::make($item->asset->inventory_number)
            ->description($name)
            ->compact()
            ->extraAttributes(['class' => 'pikat-unit'])
            ->afterHeader([
                Action::make("semua_{$item->id}")->label('Semua lengkap')->icon(Heroicon::Check)->button()->outlined()
                    ->actionJs("\$set('terima_{$item->id}', true); {$all}"),
            ])
            ->schema([
                Checkbox::make("terima_{$item->id}")->label('Unit diterima sekarang')->default(true),
                Group::make($parts->map(fn (BorrowingComponent $part): Group => self::receivedPart($item, $part))->values()->all())
                    ->visibleJs("!! \$get('terima_{$item->id}')")
                    ->extraAttributes(['class' => 'pikat-cek']),
            ]);
    }

    private static function receivedPart(BorrowingItem $item, BorrowingComponent $part): Group
    {
        $id = $part->id;
        $label = "{$item->asset->inventory_number}, {$part->component_name_snapshot}";
        $damaged = ComponentStatus::Damaged->value;
        // Dinilai server lewat rule(), bukan required(): atribut HTML-nya membuat browser menahan simpan dengan pesannya sendiri,
        // juga untuk isian yang sedang disembunyikan.
        $unchecked = fn (Get $get): bool => $get("terima_{$item->id}") && ! $get("lengkap_{$id}");

        return Group::make([
            Checkbox::make("lengkap_{$id}")->label($part->label()),
            Radio::make("alasan_{$id}")
                ->label("Alasan {$part->component_name_snapshot} tidak lengkap")
                ->hiddenLabel()
                ->options([ComponentStatus::PendingVerification->value => 'Belum kembali', $damaged => 'Rusak'])
                ->inline()
                ->visibleJs("! \$get('lengkap_{$id}')")
                ->rule('required', $unchecked)
                ->validationMessages(['required' => "{$label} belum dicek. Centang bila lengkap, atau pilih Belum kembali atau Rusak."]),
            ...($part->issued_quantity === 1 ? [] : [
                TextInput::make("kembali_{$id}")
                    ->label('Jumlah yang kembali dalam keadaan baik')
                    ->numeric()->integer()->minValue(0)->maxValue($part->issued_quantity - 1)->default(0)
                    ->suffix("dari {$part->issued_quantity}")
                    ->visibleJs("! \$get('lengkap_{$id}') && !! \$get('alasan_{$id}')")
                    ->rule('required', $unchecked)
                    ->validationMessages(['max' => 'Centang kelengkapannya bila semuanya kembali.', 'min' => 'Paling sedikit 0.', 'required' => 'Tulis berapa yang kembali.']),
            ]),
            TextInput::make("catatan_{$id}")
                ->label("Kerusakan {$part->component_name_snapshot}")
                ->visibleJs("! \$get('lengkap_{$id}') && \$get('alasan_{$id}') === '{$damaged}'")
                ->markAsRequired()
                ->rule('required', fn (Get $get): bool => $unchecked($get) && $get("alasan_{$id}") === $damaged)
                ->maxLength(1000)
                ->validationMessages(['required' => "Tulis kerusakan {$label}."]),
        ])->dense();
    }

    private static function unitSelect(Collection $items): Select
    {
        $options = BorrowingActions::unitOptions($items);

        return Select::make('unit')->label('Unit')->multiple()->options($options)
            ->default(count($options) === 1 ? array_keys($options) : [])
            ->required()
            ->validationMessages(['required' => 'Pilih unitnya.']);
    }

    /**
     * @param  Collection<int, BorrowingItem>  $items
     * @param  array<int, string>  $names
     * @return list<array{jumlah: string, nama: string, nomor: string, belum_diisi: bool}>
     */
    private static function plainLines(Collection $items, array $names): array
    {
        return $items->toBase()->groupBy(fn (BorrowingItem $item): string => $item->catalog_item_id.'|'.$names[$item->id])->map(fn (Collection $same): array => [
            'jumlah' => "{$same->count()}x",
            'nama' => $names[$same->first()->id],
            'nomor' => Ringkas::nomor($same->pluck('asset.inventory_number')),
            // null = belum diisi di Katalog, kosong = memang tanpa kelengkapan.
            'belum_diisi' => $same->first()->catalogItem->kelengkapan === null,
        ])->values()->all();
    }

    /** @return EloquentCollection<int, BorrowingItem> urut nomor inventaris */
    private static function items(Borrowing $record, BorrowingItemStatus $status): EloquentCollection
    {
        return $record->items->where('item_status', $status)->sortBy('asset.inventory_number', SORT_NATURAL);
    }

    /** @return EloquentCollection<int, BorrowingComponent> yang benar-benar diserahkan */
    private static function parts(BorrowingItem $item): EloquentCollection
    {
        return $item->components->where('issued_quantity', '>', 0);
    }

    private static function partField(BorrowingItem $item, string $name): string
    {
        return "bagian_{$item->id}_".substr(md5(Kunci::dari($name)), 0, 12);
    }
}
