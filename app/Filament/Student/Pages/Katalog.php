<?php

namespace App\Filament\Student\Pages;

use App\Filament\Support\IsianTenggat;
use App\Filament\Support\Jalankan;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Services\BorrowingWorkflow;
use App\Services\CatalogStatus;
use App\Services\SanctionService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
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

    public string $cari = '';

    public string $kategori = '';

    /** @var array<int, int> [catalog_item_id => 1]. Diperiksa ulang di server saat diajukan. */
    #[Session]
    public array $keranjang = [];

    public function updatedCari(): void
    {
        $this->resetPage();
    }

    public function updatedKategori(): void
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

        // Menekan Pinjam memulai sanksi yang menunggu, lalu langsung memberi tahu.
        if ($blokir = app(SanctionService::class)->attempt(auth()->user())) {
            Notification::make()->title('Belum bisa meminjam')->body($blokir->pesan)->danger()->persistent()->send();

            return;
        }

        $this->keranjang[$id] = 1;
    }

    public function hapus(int $id): void
    {
        unset($this->keranjang[$id]);
    }

    public function ajukanAction(): Action
    {
        return Action::make('ajukan')
            ->label('Ajukan pinjaman')
            ->icon(Heroicon::PaperAirplane)
            ->disabled($this->keranjang === [])
            ->modalHeading('Ajukan pinjaman')
            ->modalWidth(Width::Large)
            ->modalContent(fn () => view('filament.student.isi-keranjang', ['barang' => $this->barangKeranjang()]))
            ->schema([
                Textarea::make('purpose')->label('Tujuan')->markAsRequired()->rule('required')->maxLength(1000)->rows(3)
                    ->validationMessages(['required' => 'Tulis untuk apa barang ini dipinjam.'])
                    ->helperText('Contoh: praktik konfigurasi jaringan.'),
                IsianTenggat::buat('requested_due_at', 'Akan dikembalikan paling lambat', 'Toolman bisa mengubahnya saat menyetujui.'),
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
                $jumlah = [];

                foreach ($this->keranjang as $id => $nilai) {
                    $jumlah[(int) $id] = (int) $nilai;
                }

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
        $like = '%'.addcslashes(trim($this->cari), '%_\\').'%';

        $barang = CatalogItem::query()->listed()->withCardCounts()
            ->with(['category', 'manufacturer', 'coverPhoto'])
            ->when(trim($this->cari) !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('name', 'ilike', $like)
                ->orWhere('specification', 'ilike', $like)
                ->orWhereHas('manufacturer', fn (Builder $manufacturer) => $manufacturer->where('name', 'ilike', $like))))
            ->when(ctype_digit($this->kategori), fn (Builder $query) => $query->where('category_id', (int) $this->kategori))
            ->orderBy('name')
            ->paginate(12);

        return [
            'barang' => $barang,
            'sanksi' => app(SanctionService::class)->state(auth()->user()),
            'dipegang' => $this->dipegang(),
            // Teks siap tampil, bukan properti Livewire, supaya data siswa lain tidak ikut tersimpan di browser.
            'peminjam' => app(CatalogStatus::class)->borrowers($barang->pluck('id')->all()),
            'daftarKategori' => Category::where('is_active', true)->whereHas('catalogItems', fn ($items) => $items->listed())->orderBy('name')->pluck('name', 'id'),
            'totalKeranjang' => count($this->keranjang),
        ];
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

    /** @return Collection<int, CatalogItem> */
    private function barangKeranjang(): Collection
    {
        return CatalogItem::query()->listed()->whereKey(array_keys($this->keranjang))->orderBy('name')->get();
    }
}
