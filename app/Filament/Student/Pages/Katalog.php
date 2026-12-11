<?php

namespace App\Filament\Student\Pages;

use App\Filament\Support\IsianTenggat;
use App\Filament\Support\Jalankan;
use App\Filament\Support\TurDemo;
use App\Models\AssetType;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Services\BorrowingWorkflow;
use App\Services\CatalogStatus;
use App\Services\ConsumableWorkflow;
use App\Services\SanctionService;
use App\Support\Keranjang;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Session;
use Livewire\WithPagination;

class Katalog extends Page
{
    use WithPagination;

    protected static ?string $title = 'Katalog';

    protected static ?string $slug = 'katalog';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.student.katalog';

    /** Penanda tur demo (App\Filament\Support\TurDemo). Kosong di luar demo. */
    public static function getNavigationItems(): array
    {
        return TurDemo::tandaiNavigasi(parent::getNavigationItems(), 'nav-katalog');
    }

    /** 'pinjam' atau 'minta'. */
    public string $tab = 'pinjam';

    public string $cari = '';

    public string $kategori = '';

    public string $tipe = '';

    /**
     * @var array<int, int> [catalog_item_id => 1]. Dikunci: hanya tambah() dan hapus() yang mengubahnya.
     *                      Tetap dibaca lewat Keranjang::bersihkan(), dan diperiksa ulang di server saat diajukan.
     */
    #[Locked]
    #[Session]
    public array $keranjang = [];

    /** @var array<int, int> [catalog_item_id => 1]. Dikunci seperti keranjang. Jumlahnya diisi saat mengajukan. */
    #[Locked]
    #[Session]
    public array $keranjangMinta = [];

    public function pilihTab(string $tab): void
    {
        $this->tab = $tab === 'minta' ? 'minta' : 'pinjam';
        $this->kategori = '';
        $this->tipe = '';
        $this->resetPage();
    }

    public function updatedCari(): void
    {
        $this->resetPage();
    }

    public function updatedKategori(): void
    {
        $this->tipe = '';
        $this->resetPage();
    }

    public function updatedTipe(): void
    {
        $this->resetPage();
    }

    /** Satu barang paling banyak satu unit. Barang yang sudah dipegang tidak bisa dimasukkan. */
    public function tambah(int $id): void
    {
        $item = CatalogItem::query()->listed()->withAvailableCount()->find($id);

        if ($item === null || $item->available_count < 1 || isset($this->dipegang()[$id])) {
            return;
        }

        if (! isset($this->keranjang[$id]) && Keranjang::penuh($this->keranjang)) {
            $this->beriTahuPenuh();

            return;
        }

        // Menekan Pinjam memulai sanksi yang menunggu, lalu langsung memberi tahu.
        if ($blokir = app(SanctionService::class)->attempt(auth()->user())) {
            Notification::make()->title('Belum bisa meminjam')->body($blokir->pesan)->danger()->persistent()->send();

            return;
        }

        $this->keranjang = Keranjang::bersihkan($this->keranjang + [$id => 1]);
    }

    public function hapus(int $id): void
    {
        unset($this->keranjang[$id]);
    }

    /** Menekan Minta juga memulai sanksi yang menunggu. */
    public function tambahMinta(int $id): void
    {
        $item = CatalogItem::query()->requestable()->withStock()->find($id);

        if ($item === null || $item->availableStock() < 1) {
            return;
        }

        if (! isset($this->keranjangMinta[$id]) && Keranjang::penuh($this->keranjangMinta)) {
            $this->beriTahuPenuh();

            return;
        }

        if ($blokir = app(SanctionService::class)->attempt(auth()->user())) {
            Notification::make()->title('Belum bisa meminta')->body($blokir->pesan)->danger()->persistent()->send();

            return;
        }

        $this->keranjangMinta = Keranjang::bersihkan($this->keranjangMinta + [$id => 1]);
    }

    public function hapusMinta(int $id): void
    {
        unset($this->keranjangMinta[$id]);
    }

    public function ajukanMintaAction(): Action
    {
        return Action::make('ajukanMinta')
            ->label('Ajukan permintaan')
            ->icon(Heroicon::PaperAirplane)
            ->extraAttributes(fn (): array => TurDemo::tanda('aksi-ajukan-permintaan'))
            ->extraModalWindowAttributes(fn (): array => TurDemo::tanda('jendela-minta'))
            ->disabled(Keranjang::bersihkan($this->keranjangMinta) === [])
            ->modalHeading('Ajukan permintaan')
            ->modalDescription('Toolman menentukan jumlah yang diberikan. Barang ini tidak perlu dikembalikan.')
            ->modalWidth(Width::Large)
            ->schema(fn (): array => [
                ...$this->barangMinta()->map(fn (CatalogItem $item): TextInput => $this->isianJumlah($item))->all(),
                Textarea::make('purpose')->label('Tujuan')->markAsRequired()->rule('required')->maxLength(1000)->rows(3)
                    ->validationMessages(['required' => 'Tulis untuk apa barang ini diminta.']),
            ])
            ->modalSubmitActionLabel('Ajukan')
            ->action(function (Action $action, array $data, ConsumableWorkflow $workflow): void {
                $jumlah = [];

                // Hanya barang yang tampil di jendela. Yang sudah tidak dapat diminta ikut hilang dari keranjang.
                foreach ($this->barangMinta()->modelKeys() as $id) {
                    $jumlah[$id] = (int) ($data["jumlah_{$id}"] ?? 0);
                }

                Jalankan::aksi(
                    $action,
                    fn () => $workflow->request(auth()->user(), $data['purpose'], $jumlah),
                    'Permintaan terkirim',
                    'Tunggu keputusan Toolman. Kamu bisa memantaunya di Pinjaman saya.',
                );

                $this->keranjangMinta = [];
                $this->redirect(PinjamanSaya::getUrl());
            });
    }

    public function ajukanAction(): Action
    {
        return Action::make('ajukan')
            ->label('Ajukan pinjaman')
            ->icon(Heroicon::PaperAirplane)
            ->extraAttributes(fn (): array => TurDemo::tanda('aksi-ajukan-pinjaman'))
            ->extraModalWindowAttributes(fn (): array => TurDemo::tanda('jendela-ajukan'))
            ->disabled(Keranjang::bersihkan($this->keranjang) === [])
            ->modalHeading('Ajukan pinjaman')
            ->modalWidth(Width::Large)
            ->modalContent(fn () => view('filament.student.isi-keranjang', ['barang' => $this->barangKeranjang()]))
            ->schema([
                Textarea::make('purpose')->label('Tujuan')->markAsRequired()->rule('required')->maxLength(1000)->rows(3)
                    ->validationMessages(['required' => 'Tulis untuk apa barang ini dipinjam.'])
                    ->helperText('Contoh: praktik konfigurasi jaringan.'),
                IsianTenggat::buat('requested_due_at', __('peminjaman.waktu_kembali'), 'Toolman bisa mengubahnya saat menyetujui.'),
                // Dinilai ulang saat dikirim, jadi tetap muncul bila batasnya lewat selagi jendela terbuka.
                Checkbox::make('konfirmasi_batas')->label('Ajukan tetap')
                    ->visible(fn (): bool => $this->lewatBatas()->isNotEmpty())
                    ->accepted()
                    ->validationMessages(['accepted' => 'Centang "Ajukan tetap" bila tetap ingin mengajukan.'])
                    ->helperText(fn (): string => $this->lewatBatas()->map(fn (CatalogItem $item): string => $item->cutoffWarning())->implode(' ')
                        .' Pengajuanmu tetap dikirim, tapi bisa ditolak.'),
            ])
            ->modalSubmitActionLabel(fn (): string => $this->lewatBatas()->isNotEmpty() ? 'Ajukan tetap' : 'Ajukan')
            ->action(function (Action $action, array $data, BorrowingWorkflow $workflow): void {
                $jumlah = Keranjang::bersihkan($this->keranjang);

                Jalankan::aksi(
                    $action,
                    fn () => $workflow->request(
                        auth()->user(),
                        $data['purpose'],
                        Carbon::parse($data['requested_due_at'], 'UTC'),
                        $jumlah,
                        (bool) ($data['konfirmasi_batas'] ?? false),
                    ),
                    'Pengajuan terkirim',
                    'Tunggu persetujuan Toolman. Kamu bisa memantaunya di Pinjaman saya.',
                );

                $this->keranjang = [];
                $this->redirect(PinjamanSaya::getUrl());
            });
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $minta = $this->tab === 'minta';
        // Tiap kata harus cocok, karena nama turunan memisahkan tipe, model, dan pabrikan.
        $kata = preg_split('/\s+/', mb_substr(trim($this->cari), 0, 100), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $barang = CatalogItem::query()
            ->when($minta, fn (Builder $query) => $query->requestable()->withStock(), fn (Builder $query) => $query->listed()->withCardCounts())
            ->with(['category', 'type', 'manufacturer', 'coverPhoto'])
            ->tap(fn (Builder $query) => collect($kata)->each(fn (string $satu) => $query->matching($satu)))
            ->when(ctype_digit($this->kategori), fn (Builder $query) => $query->where('category_id', (int) $this->kategori))
            ->when(ctype_digit($this->tipe), fn (Builder $query) => $query->where('type_id', (int) $this->tipe))
            ->orderByType()
            ->orderBy('name')
            ->paginate(12);

        return [
            'barang' => $barang,
            // Satu bagian per tipe di halaman ini. Kunci 0 untuk jenis tanpa tipe.
            'kelompok' => $barang->getCollection()->groupBy(fn (CatalogItem $item): int => $item->type_id ?? 0),
            'sanksi' => app(SanctionService::class)->state(auth()->user()),
            'dipegang' => $this->dipegang(),
            // Teks siap tampil, bukan properti Livewire, supaya data siswa lain tidak ikut tersimpan di browser.
            'peminjam' => $minta ? [] : app(CatalogStatus::class)->borrowers($barang->pluck('id')->all()),
            'daftarKategori' => Category::where('is_active', true)->whereHas('catalogItems', fn ($items) => $minta ? $items->requestable() : $items->listed())->orderBy('name')->pluck('name', 'id'),
            'daftarTipe' => AssetType::query()->with('category')
                ->when(ctype_digit($this->kategori), fn (Builder $query) => $query->where('category_id', (int) $this->kategori))
                ->whereHas('catalogItems', fn ($items) => $minta ? $items->requestable() : $items->listed())
                ->orderBy('name')->orderBy('id')->get()
                ->mapWithKeys(fn (AssetType $type): array => [$type->id => ctype_digit($this->kategori) ? $type->name : "{$type->name} ({$type->category->name})"]),
            'totalKeranjang' => count(Keranjang::bersihkan($this->keranjang)),
            'totalMinta' => count(Keranjang::bersihkan($this->keranjangMinta)),
        ];
    }

    private function beriTahuPenuh(): void
    {
        Notification::make()->title('Keranjang penuh')
            ->body('Paling banyak '.Keranjang::MAKS_BARANG.' barang sekali ajukan. Ajukan dulu, lalu pilih lagi.')
            ->warning()->send();
    }

    /** @return array<int, string> [catalog_item_id => nomor transaksi] */
    private function dipegang(): array
    {
        return app(CatalogStatus::class)->heldBy(auth()->user());
    }

    /** @return Collection<int, CatalogItem> */
    private function lewatBatas(): Collection
    {
        return $this->barangKeranjang()->filter(fn (CatalogItem $item): bool => $item->isAfterCutoff(now()));
    }

    private function isianJumlah(CatalogItem $item): TextInput
    {
        $tersedia = $item->availableStock();
        $batas = min($tersedia, $item->max_per_request ?? $tersedia);

        return TextInput::make("jumlah_{$item->id}")
            ->label($item->name)
            ->numeric()->integer()->minValue(1)->maxValue($batas)->required()
            ->suffix($item->stockBalance->unit)
            ->helperText("Tersedia {$item->stockBalance->label($tersedia)}."
                .($item->max_per_request === null ? '' : " Maksimal {$item->stockBalance->label($item->max_per_request)} per permintaan."))
            ->validationMessages([
                'required' => 'Isi jumlahnya.',
                'min' => 'Jumlah minimal 1.',
                'max' => 'Paling banyak '.$item->stockBalance->label($batas).'.',
            ]);
    }

    /** @return Collection<int, CatalogItem> */
    private function barangMinta(): Collection
    {
        return CatalogItem::query()->requestable()->withStock()->whereKey(array_keys(Keranjang::bersihkan($this->keranjangMinta)))->orderBy('name')->get();
    }

    /** @return Collection<int, CatalogItem> */
    private function barangKeranjang(): Collection
    {
        return CatalogItem::query()->listed()->whereKey(array_keys(Keranjang::bersihkan($this->keranjang)))->orderBy('name')->get();
    }
}
