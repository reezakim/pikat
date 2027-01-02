<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\BorrowingType;
use App\Filament\Admin\Actions\BorrowingActions;
use App\Filament\Support\FotoBarang;
use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Models\CatalogItem;
use App\Models\User;
use App\Support\Ringkas;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Layout\View;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection as BaseCollection;
use Livewire\Attributes\On;
use Livewire\Attributes\Reactive;

abstract class Antrean extends TableWidget
{
    protected static bool $isLazy = false;

    protected static bool $isDiscovered = false;

    /** Memuat elemen polling di luar tabel (lihat view-nya). */
    protected string $view = 'filament.admin.widgets.antrean';

    protected const PER_HALAMAN = 10;

    private int $jumlah = 0;

    /** @var array<int, string>|null */
    private ?array $namaJenis = null;

    #[Reactive]
    public ?string $cari = '';

    #[Reactive]
    public ?string $jenis = 'semua';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->isOperator();
    }

    public function updatedCari(): void
    {
        $this->resetPage();
    }

    public function updatedJenis(): void
    {
        $this->resetPage();
    }

    #[On(BorrowingActions::REFRESH_EVENT)]
    public function muatUlang(): void
    {
        $this->flushCachedTableRecords();
        $this->namaJenis = null;
    }

    /** Nama pendek antrean, untuk baris "Kosong: ..." di Meja Toolman. */
    abstract protected function sebutan(): string;

    /** Nada titik status nyata di kepala grup (tunggu, siap, pinjam, periksa, bahaya, sela). */
    protected function nada(): string
    {
        return 'sela';
    }

    protected function tipeDipilih(): ?BorrowingType
    {
        return match ($this->jenis) {
            'pinjam' => BorrowingType::Loan,
            'minta' => BorrowingType::Request,
            default => null,
        };
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return [
            'kosong' => $this->jumlah === 0,
            'sebutan' => $this->sebutan(),
            'nada' => $this->nada(),
        ];
    }

    /** $hitungan: teks sesudah judul bila bukan sekadar jumlah baris. */
    protected function siapkan(Table $table, Builder $query, string $judul, string $kosong, string $saran, ?string $hitungan = null): Table
    {
        $this->jumlah = $jumlah = (clone $query)->count();
        $mencari = filled($this->cari) || $this->tipeDipilih() !== null;

        return $table
            ->query($query)
            ->heading("{$judul} ".($hitungan ?? "({$jumlah})"))
            // Satu halaman tidak perlu bilah halaman di kakinya.
            ->paginated($jumlah > static::PER_HALAMAN ? [static::PER_HALAMAN] : false)
            ->defaultPaginationPageOption(static::PER_HALAMAN)
            ->columns([
                View::make('filament.admin.widgets.baris-antrean')->viewData(['isi' => fn (Model $record): array => $this->baris($record)]),
            ])
            ->emptyStateIcon($mencari ? Heroicon::OutlinedMagnifyingGlass : Heroicon::OutlinedCheckCircle)
            ->emptyStateHeading($mencari ? 'Tidak ada yang cocok' : $kosong)
            ->emptyStateDescription($mencari ? 'Ubah pencarian atau pilihan jenis pengajuan.' : $saran);
    }

    /**
     * Isi satu baris antrean, digambar oleh baris-antrean.blade.php.
     *
     * @return array{
     *     foto?: ?string, kotak?: bool, avatar?: ?string, judul: string, bawah?: ?string, nomor?: ?string,
     *     tag?: array{teks: string, kelas: string},
     *     thumbs?: array{daftar: list<array{url: string, alt: string}>, sisa: int},
     *     barang?: list<array{jumlah?: ?string, nama: string, nomor?: string, kurang?: ?string}>,
     *     catatan?: ?string, lencana?: list<array{teks: string, warna: string|array<mixed>|null, ikon?: mixed}>,
     *     waktu?: ?string, waktu_sub?: ?string, terlambat?: bool,
     * }
     */
    abstract protected function baris(Model $record): array;

    /** @return array{judul: string, bawah: string, avatar: ?string} */
    protected function peminjam(User $peminjam): array
    {
        return [
            'judul' => $peminjam->name,
            'bawah' => $peminjam->keteranganPeminjam(),
            'avatar' => $peminjam->getFilamentAvatarUrl(),
        ];
    }

    /** @return array{teks: string, kelas: string} */
    protected function tagJenis(Borrowing $pinjaman): array
    {
        return $pinjaman->isRequest()
            ? ['teks' => 'Minta', 'kelas' => 'is-minta']
            : ['teks' => 'Pinjam', 'kelas' => 'is-pinjam'];
    }

    /**
     * Maksimal 2 thumbnail 36x36px dari jenis barang yang berlaku pada baris ini, ditambah hitungan sisa (+N).
     *
     * @param  BaseCollection<int, BorrowingItem>|Collection<int, BorrowingItem>  $barang
     * @return array{daftar: list<array{url: string, alt: string}>, sisa: int}
     */
    protected function thumbnailBarang(BaseCollection $barang): array
    {
        $unik = $barang
            ->filter(fn (BorrowingItem $item): bool => $item->catalogItem !== null)
            ->unique(fn (BorrowingItem $item): string => (string) $item->catalog_item_id)
            ->values();

        $daftar = $unik->take(2)->map(fn (BorrowingItem $item): array => [
            'url' => FotoBarang::url($item->asset?->photo ?? $item->catalogItem->coverPhoto, $item->catalogItem),
            'alt' => '',
        ])->values()->all();

        return [
            'daftar' => $daftar,
            'sisa' => max(0, $unik->count() - 2),
        ];
    }

    /**
     * Barang satu transaksi, satu baris per jenis dengan nomor unit yang diringkas.
     *
     * @return list<array{jumlah: string, nama: string, nomor: string, kurang: ?string}>
     */
    protected function barang(Borrowing $pinjaman): array
    {
        return array_map(fn (array $baris): array => [
            'jumlah' => $baris['jumlah'],
            'nama' => $baris['nama'],
            'nomor' => Ringkas::nomor($baris['items']->pluck('asset.inventory_number')),
            'kurang' => $baris['kurang'],
        ], $pinjaman->itemLines());
    }

    /** Nama pendek jenis. Yang namanya kembar di halaman ini diberi spesifikasinya. $jalur: letak jenisnya di record antrean. */
    protected function namaJenis(CatalogItem $item, string $jalur = 'catalogItem'): string
    {
        $this->namaJenis ??= Ringkas::daftarNama($this->getTableRecords()->pluck($jalur)->filter());

        return $this->namaJenis[$item->id] ?? Ringkas::nama($item);
    }
}
