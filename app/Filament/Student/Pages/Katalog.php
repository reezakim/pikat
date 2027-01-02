<?php

namespace App\Filament\Student\Pages;

use App\Filament\Support\IsianTenggat;
use App\Filament\Support\Jalankan;
use App\Filament\Support\TurDemo;
use App\Models\AssetType;
use App\Models\Borrowing;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\User;
use App\Services\BorrowingWorkflow;
use App\Services\CatalogStatus;
use App\Services\ConsumableWorkflow;
use App\Services\LoanGroups;
use App\Services\SanctionService;
use App\Support\KartuPinjam;
use App\Support\KataCari;
use App\Support\Keranjang;
use App\Support\Waktu;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as SupportCollection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Session;
use Livewire\WithPagination;

class Katalog extends Page
{
    use WithPagination;

    private const PER_HALAMAN = 12;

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
     * @var array<int, int> [catalog_item_id => jumlah unit], id mana pun dari kelompoknya. Dikunci: hanya tambah(),
     *                      kurang(), dan hapus() yang mengubahnya. Tetap dibaca lewat Keranjang::bersihkan(), dan diperiksa ulang di server saat diajukan.
     */
    #[Locked]
    #[Session]
    public array $keranjang = [];

    /** @var array<int, int> [catalog_item_id => 1]. Dikunci seperti keranjang. Jumlahnya diisi saat mengajukan. */
    #[Locked]
    #[Session]
    public array $keranjangMinta = [];

    /**
     * Ringkasan layar Konfirmasi ATM setelah siswa berhasil mengirim pengajuan. Dikunci agar kode tidak bisa diubah client.
     *
     * @var ?array{
     *   id: int,
     *   kode: string,
     *   jenis: 'pinjam'|'minta',
     *   ringkasan_jumlah: string,
     *   daftar_barang: list<array{nama: string, jumlah: string}>,
     *   waktu_kembali: ?string,
     *   auto_logout_detik: int,
     *   url_struk: ?string,
     *   auto_print: bool,
     * }
     */
    #[Locked]
    public ?array $konfirmasiAtm = null;

    /** Dibaca sekali per permintaan. Private, jadi tidak ikut dikirim Livewire ke browser. */
    private ?SupportCollection $kartu = null;

    /** @var ?array<string, array{jumlah: int, nomor: list<string>}> */
    private ?array $dipegang = null;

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

    public function pilihKategori(string $id): void
    {
        $this->kategori = $id;
        $this->tipe = '';
        $this->resetPage();
    }

    public function pilihTipe(string $id): void
    {
        $this->tipe = $id;
        $this->resetPage();
    }

    /** Keluar dari sesi PC meja Toolman/kiosk secara resmi setelah siswa menekan "Selesai & Keluar Akun" atau saat hitung mundur habis. */
    public function keluarKiosk(): void
    {
        Filament::auth()->logout();
        session()->invalidate();
        session()->regenerateToken();

        $this->redirect(Filament::getLoginUrl(), navigate: false);
    }

    /** Membatalkan hitung mundur ATM, mempertahankan sesi, dan mengarahkan siswa ke halaman Pinjaman saya. */
    public function lanjutkanSesi(): void
    {
        $this->konfirmasiAtm = null;
        $this->redirect(PinjamanSaya::getUrl());
    }

    /** Menutup overlay Konfirmasi ATM dan tetap berada di halaman Katalog. */
    public function tutupKonfirmasiAtm(): void
    {
        $this->konfirmasiAtm = null;
    }

    /** Satu unit lagi dari kartu ini, sampai unit tersedia atau sisa jatahnya habis. */
    public function tambah(int $id): void
    {
        $kartu = $this->kartuDari($id);

        if ($kartu === null || ($this->isiKeranjang()[$kartu->kunci] ?? 0) >= $this->batasTambah($kartu)) {
            return;
        }

        if (Keranjang::penuh($this->keranjang)) {
            $this->beriTahuPenuh('unit');

            return;
        }

        // Menekan Pinjam memulai sanksi yang menunggu, lalu langsung memberi tahu.
        if ($blokir = app(SanctionService::class)->attempt(auth()->user())) {
            Notification::make()->title('Belum bisa meminjam')->body($blokir->pesan)->danger()->persistent()->send();

            return;
        }

        $this->ubahJumlah($kartu, 1);
    }

    /** Satu unit kurang. Pada jumlah 1, kartunya keluar dari keranjang. */
    public function kurang(int $id): void
    {
        if ($kartu = $this->kartuDari($id)) {
            $this->ubahJumlah($kartu, -1);
        }
    }

    public function hapus(int $id): void
    {
        if ($kartu = $this->kartuDari($id)) {
            $this->ubahJumlah($kartu, -Keranjang::MAKS_BARANG);
        }
    }

    /** Menekan Minta juga memulai sanksi yang menunggu. */
    public function tambahMinta(int $id): void
    {
        $item = CatalogItem::query()->requestable()->withStock()->find($id);

        if ($item === null || $item->availableStock() < 1) {
            return;
        }

        if (! isset($this->keranjangMinta[$id]) && Keranjang::penuh($this->keranjangMinta)) {
            $this->beriTahuPenuh('barang');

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
            ->extraAttributes(fn (): array => Keranjang::bersihkan($this->keranjangMinta) !== [] ? TurDemo::tanda('aksi-ajukan-permintaan') : [])
            ->extraModalWindowAttributes(fn (): array => TurDemo::tanda('jendela-minta'))
            ->disabled(Keranjang::bersihkan($this->keranjangMinta) === [])
            ->modalHeading('Ajukan permintaan')
            ->modalDescription('Toolman menentukan jumlah yang diberikan. Barang ini tidak perlu dikembalikan.')
            ->modalWidth(Width::Large)
            ->schema(fn (): array => [
                ...$this->barangMinta()->map(fn (CatalogItem $item): Group => $this->isianJumlah($item))->all(),
                Textarea::make('purpose')->label('Tujuan')->markAsRequired()->rule('required')->maxLength(1000)->rows(3)
                    ->validationMessages(['required' => 'Tulis untuk apa barang ini diminta.']),
            ])
            ->modalSubmitActionLabel('Ajukan')
            ->action(function (Action $action, array $data, ConsumableWorkflow $workflow): void {
                $barangDipilih = $this->barangMinta();
                $jumlah = [];

                // Hanya barang yang tampil di jendela. Yang sudah tidak dapat diminta ikut hilang dari keranjang.
                foreach ($barangDipilih->modelKeys() as $id) {
                    $jumlah[$id] = (int) ($data["jumlah_{$id}"] ?? 0);
                }

                /** @var Borrowing $borrowing */
                $borrowing = Jalankan::coba(
                    $action,
                    fn (): Borrowing => $workflow->request(auth()->user(), $data['purpose'], $jumlah),
                );

                Notification::make()
                    ->title('Permintaan terkirim')
                    ->body('Tunggu keputusan Toolman. Statusnya ada di Pinjaman saya.')
                    ->success()
                    ->send();

                $daftar = $barangDipilih->map(fn (CatalogItem $item): array => [
                    'nama' => $item->name,
                    'jumlah' => $item->stockBalance->label($jumlah[$item->id]),
                ])->values()->all();

                $this->keranjangMinta = [];
                $this->konfirmasiAtm = [
                    'id' => $borrowing->id,
                    'kode' => $borrowing->transaction_number,
                    'jenis' => 'minta',
                    'ringkasan_jumlah' => count($daftar).' jenis barang',
                    'daftar_barang' => $daftar,
                    'waktu_kembali' => null,
                    'auto_logout_detik' => $this->detikAutoLogoutKiosk(),
                    'url_struk' => $this->strukSiswaAktif()
                        ? route('siswa.peminjaman.struk', ['borrowing' => $borrowing, 'auto' => 1])
                        : null,
                    'auto_print' => $this->autoPrintKiosk(),
                ];
            });
    }

    public function ajukanAction(): Action
    {
        return Action::make('ajukan')
            ->label('Ajukan pinjaman')
            ->icon(Heroicon::PaperAirplane)
            ->extraAttributes(fn (): array => Keranjang::bersihkan($this->keranjang) !== [] ? TurDemo::tanda('aksi-ajukan-pinjaman') : [])
            ->extraModalWindowAttributes(fn (): array => TurDemo::tanda('jendela-ajukan'))
            ->disabled(Keranjang::bersihkan($this->keranjang) === [])
            ->modalHeading('Ajukan pinjaman')
            ->modalWidth(Width::Large)
            ->modalContent(fn () => view('filament.student.isi-keranjang', ['isi' => $this->barisKeranjang()]))
            ->schema([
                Textarea::make('purpose')->label('Tujuan')->markAsRequired()->rule('required')->maxLength(1000)->rows(3)
                    ->validationMessages(['required' => 'Tulis untuk apa barang ini dipinjam.'])
                    ->helperText('Contoh: praktik konfigurasi jaringan.'),
                IsianTenggat::buat('requested_due_at', __('peminjaman.waktu_kembali')),
                // Dinilai ulang saat dikirim, jadi tetap muncul bila batasnya lewat selagi jendela terbuka.
                Checkbox::make('konfirmasi_batas')->label('Ajukan tetap')
                    ->visible(fn (): bool => $this->lewatBatas()->isNotEmpty())
                    ->accepted()
                    ->validationMessages(['accepted' => 'Centang "Ajukan tetap" bila tetap ingin mengajukan.'])
                    ->helperText(fn (): string => $this->lewatBatas()->map(fn (KartuPinjam $kartu): string => $kartu->peringatanBatasJam())->implode(' ')
                        .' Pengajuan tetap dikirim, tapi bisa ditolak.'),
            ])
            ->modalSubmitActionLabel(fn (): string => $this->lewatBatas()->isNotEmpty() ? 'Ajukan tetap' : 'Ajukan')
            ->action(function (Action $action, array $data, BorrowingWorkflow $workflow): void {
                $baris = $this->barisKeranjang();
                // Hanya barang yang tampil di jendela. Yang sudah tidak dapat dipinjam ikut hilang dari keranjang.
                $jumlah = $baris->mapWithKeys(fn (array $satu): array => [$satu['kartu']->id() => $satu['jumlah']])->all();

                /** @var Borrowing $borrowing */
                $borrowing = Jalankan::coba(
                    $action,
                    fn (): Borrowing => $workflow->request(
                        auth()->user(),
                        $data['purpose'],
                        Carbon::parse($data['requested_due_at'], 'UTC'),
                        $jumlah,
                        (bool) ($data['konfirmasi_batas'] ?? false),
                    ),
                );

                Notification::make()
                    ->title('Pengajuan terkirim')
                    ->body('Tunggu persetujuan Toolman. Statusnya ada di Pinjaman saya.')
                    ->success()
                    ->send();

                $totalUnit = $baris->sum('jumlah');
                $totalJenis = $baris->count();

                $this->keranjang = [];
                $this->konfirmasiAtm = [
                    'id' => $borrowing->id,
                    'kode' => $borrowing->transaction_number,
                    'jenis' => 'pinjam',
                    'ringkasan_jumlah' => $totalJenis > 1 ? "{$totalUnit} unit ({$totalJenis} jenis)" : "{$totalUnit} unit",
                    'daftar_barang' => $baris->map(fn (array $satu): array => [
                        'nama' => $satu['kartu']->nama,
                        'jumlah' => "{$satu['jumlah']} unit",
                    ])->values()->all(),
                    'waktu_kembali' => Waktu::tampil($borrowing->requested_due_at),
                    'auto_logout_detik' => $this->detikAutoLogoutKiosk(),
                    'url_struk' => $this->strukSiswaAktif()
                        ? route('siswa.peminjaman.struk', ['borrowing' => $borrowing, 'auto' => 1])
                        : null,
                    'auto_print' => $this->autoPrintKiosk(),
                ];
            });
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $minta = $this->tab === 'minta';
        /** @var User $pengguna */
        $pengguna = auth()->user();
        // Tiap kata harus cocok, karena nama turunan memisahkan tipe, model, dan pabrikan.
        $kata = KataCari::pisah($this->cari);

        $cocok = CatalogItem::query()
            ->when($minta, fn (Builder $query) => $query->requestable(), fn (Builder $query) => $query->listed($pengguna))
            ->tap(fn (Builder $query) => collect($kata)->each(fn (string $satu) => $query->matching($satu)))
            ->when(ctype_digit($this->kategori), fn (Builder $query) => $query->where('category_id', (int) $this->kategori))
            ->when(ctype_digit($this->tipe), fn (Builder $query) => $query->where('type_id', (int) $this->tipe));

        $barang = $minta
            ? $cocok->withStock()->with(['category', 'type', 'manufacturer', 'coverPhoto'])->orderByType()->orderBy('name')->paginate(self::PER_HALAMAN)
            : $this->halamanKartu($cocok->pluck('id')->all());

        return [
            'barang' => $barang,
            'sanksi' => app(SanctionService::class)->state(auth()->user()),
            'dipegang' => $minta ? [] : $this->dipegang(),
            // Teks siap tampil, bukan properti Livewire, supaya data peminjam lain tidak ikut tersimpan di browser.
            'peminjam' => $minta ? [] : app(CatalogStatus::class)->borrowers($barang->getCollection(), $pengguna),
            'isiKeranjang' => $minta ? [] : $this->isiKeranjang(),
            'daftarKategori' => Category::where('is_active', true)->whereHas('catalogItems', fn ($items) => $minta ? $items->requestable() : $items->listed($pengguna))->orderBy('name')->pluck('name', 'id'),
            'daftarTipe' => ctype_digit($this->kategori)
                ? AssetType::query()
                    ->where('category_id', (int) $this->kategori)
                    ->whereHas('catalogItems', fn ($items) => $minta ? $items->requestable() : $items->listed($pengguna))
                    ->orderBy('name')->orderBy('id')
                    ->pluck('name', 'id')
                : collect(),
            'totalKeranjang' => array_sum($this->isiKeranjang()),
            'totalMinta' => count(Keranjang::bersihkan($this->keranjangMinta)),
            'barisKeranjang' => $minta ? collect() : $this->barisKeranjang(),
            'daftarMintaKeranjang' => $minta && Keranjang::bersihkan($this->keranjangMinta) !== [] ? $this->barangMinta() : collect(),
            'lewatBatas' => $minta ? collect() : $this->lewatBatas(),
            'maksKeranjang' => Keranjang::MAKS_BARANG,
        ];
    }

    /** Akun ruang demo tidak di-auto-logout diam-diam supaya alur tur demo tidak terputus. */
    private function detikAutoLogoutKiosk(): int
    {
        /** @var ?User $pengguna */
        $pengguna = auth()->user();

        if ($pengguna?->demo_room_id !== null) {
            return 0;
        }

        return max(0, (int) config('pikat.kiosk_auto_logout_detik', 15));
    }

    private function strukSiswaAktif(): bool
    {
        return (bool) config('pikat.kiosk_struk_aktif', false);
    }

    /** Cetak otomatis saat layar ATM muncul; selalu mati bila struk nonaktif atau di ruang demo. */
    private function autoPrintKiosk(): bool
    {
        /** @var ?User $pengguna */
        $pengguna = auth()->user();

        if (! $this->strukSiswaAktif() || $pengguna?->demo_room_id !== null) {
            return false;
        }

        return (bool) config('pikat.kiosk_auto_print', false);
    }

    private function beriTahuPenuh(string $satuan): void
    {
        Notification::make()->title('Keranjang penuh')
            ->body('Paling banyak '.Keranjang::MAKS_BARANG." {$satuan} sekali ajukan. Ajukan dulu, lalu pilih lagi.")
            ->warning()->send();
    }

    /**
     * Kartu yang salah satu jenisnya cocok dengan pencarian. Isi kartunya tetap seluruh kelompok.
     *
     * @param  array<int, int>  $cocok
     * @return LengthAwarePaginator<int, KartuPinjam>
     */
    private function halamanKartu(array $cocok): LengthAwarePaginator
    {
        $kartu = $this->kartu()->filter(fn (KartuPinjam $satu): bool => array_intersect($satu->jenis->modelKeys(), $cocok) !== []);
        $halaman = max(1, (int) $this->getPage());

        return new LengthAwarePaginator($kartu->forPage($halaman, self::PER_HALAMAN), $kartu->count(), self::PER_HALAMAN, $halaman);
    }

    /** @return SupportCollection<string, KartuPinjam> */
    private function kartu(): SupportCollection
    {
        return $this->kartu ??= app(LoanGroups::class)->cards(auth()->user());
    }

    private function kartuDari(int $id): ?KartuPinjam
    {
        $kunci = array_key_first(app(LoanGroups::class)->combine([$id => 1], $this->kartu())['jumlah']);

        return $kunci === null ? null : $this->kartu()->get($kunci);
    }

    /** @return array<string, int> [kunci kartu => jumlah unit] */
    private function isiKeranjang(): array
    {
        return app(LoanGroups::class)->combine(Keranjang::bersihkan($this->keranjang), $this->kartu())['jumlah'];
    }

    /** Ditulis ulang per kartu, jadi isi lama yang memuat dua jenis dari satu kelompok ikut digabung. */
    private function ubahJumlah(KartuPinjam $kartu, int $selisih): void
    {
        $isi = $this->isiKeranjang();
        $isi[$kartu->kunci] = max(0, ($isi[$kartu->kunci] ?? 0) + $selisih);

        $this->keranjang = Keranjang::bersihkan(collect($isi)->mapWithKeys(fn (int $jumlah, string $kunci): array => [$this->kartu()[$kunci]->id() => $jumlah])->all());
    }

    /** Jumlah terbanyak di keranjang untuk kartu ini: unit tersedia atau sisa jatah, mana yang lebih kecil. */
    private function batasTambah(KartuPinjam $kartu): int
    {
        return $kartu->bolehDiambil($this->dipegang()[$kartu->kunci]['jumlah'] ?? 0);
    }

    /** @return SupportCollection<int, array{kartu: KartuPinjam, jumlah: int, batas: int}> */
    private function barisKeranjang(): SupportCollection
    {
        return collect($this->isiKeranjang())->map(fn (int $jumlah, string $kunci): array => [
            'kartu' => $this->kartu()[$kunci], 'jumlah' => $jumlah, 'batas' => $this->batasTambah($this->kartu()[$kunci]),
        ])->values();
    }

    /** @return array<string, array{jumlah: int, nomor: list<string>}> [kunci kartu => yang diajukan, disetujui, atau dipinjam] */
    private function dipegang(): array
    {
        return $this->dipegang ??= app(LoanGroups::class)->heldBy(auth()->user());
    }

    /** @return SupportCollection<string, KartuPinjam> */
    private function lewatBatas(): SupportCollection
    {
        return $this->kartu()->only(array_keys($this->isiKeranjang()))->filter(fn (KartuPinjam $kartu): bool => $kartu->lewatBatasJam(now()));
    }

    private function isianJumlah(CatalogItem $item): Group
    {
        $tersedia = $item->availableStock();
        $batas = min($tersedia, $item->max_per_request ?? $tersedia);
        $field = "jumlah_{$item->id}";

        return Group::make([
            TextInput::make($field)
                ->label($item->name)
                ->numeric()->integer()->minValue(1)->maxValue($batas)->required()
                ->suffix($item->stockBalance->unit)
                ->extraInputAttributes(['inputmode' => 'numeric'])
                ->validationMessages([
                    'required' => 'Isi jumlahnya.',
                    'min' => 'Jumlah minimal 1.',
                    'max' => 'Paling banyak '.$item->stockBalance->label($batas).'.',
                ]),
            View::make('filament.partials.isian-jumlah-stok')
                ->viewData(fn (Get $get): array => [
                    'field' => $field,
                    'nama' => $item->name,
                    'tersedia' => $tersedia,
                    'batas' => $batas,
                    'min' => 1,
                    'satuan' => $item->stockBalance->unit,
                    'kemasan' => $item->stockBalance->unit_note,
                    'diminta' => null,
                    'maksPerPermintaan' => $item->max_per_request,
                    'ambangMenipis' => $item->low_stock_threshold,
                    'nilaiAwal' => $get($field),
                ]),
        ])->extraAttributes(['class' => 'pikat-bahan-grup']);
    }

    /** @return Collection<int, CatalogItem> */
    private function barangMinta(): Collection
    {
        return CatalogItem::query()->requestable()->withStock()->whereKey(array_keys(Keranjang::bersihkan($this->keranjangMinta)))->orderBy('name')->get();
    }
}
