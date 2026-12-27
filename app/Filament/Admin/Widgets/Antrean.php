<?php

namespace App\Filament\Admin\Widgets;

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

    public static function canView(): bool
    {
        return (bool) auth()->user()?->isOperator();
    }

    #[On(BorrowingActions::REFRESH_EVENT)]
    public function muatUlang(): void
    {
        $this->flushCachedTableRecords();
        $this->namaJenis = null;
    }

    /** Nama pendek antrean, untuk baris "Kosong: ..." di Meja Toolman. */
    abstract protected function sebutan(): string;

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return ['kosong' => $this->jumlah === 0, 'sebutan' => $this->sebutan()];
    }

    /** $hitungan: teks sesudah judul bila bukan sekadar jumlah baris. */
    protected function siapkan(Table $table, Builder $query, string $judul, string $kosong, string $saran, ?string $hitungan = null): Table
    {
        $this->jumlah = $jumlah = (clone $query)->count();
        $mencari = filled($this->cari);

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
            ->emptyStateDescription($mencari ? 'Coba nama peminjam, nomor inventaris, atau nama barang lain.' : $saran);
    }

    /**
     * Isi satu baris antrean, digambar oleh baris-antrean.blade.php.
     *
     * @return array{
     *     foto: string, kotak?: bool, judul: string, bawah?: ?string, nomor?: ?string,
     *     barang?: list<array{jumlah?: ?string, nama: string, nomor?: string, kurang?: ?string}>,
     *     catatan?: ?string, lencana?: list<array{teks: string, warna: string|array<mixed>|null, ikon?: mixed}>,
     *     waktu?: ?string, terlambat?: bool,
     * }
     */
    abstract protected function baris(Model $record): array;

    /** @return array{foto: string, judul: string, bawah: string} */
    protected function peminjam(User $peminjam): array
    {
        return [
            'foto' => filament()->getUserAvatarUrl($peminjam),
            'judul' => $peminjam->name,
            'bawah' => $peminjam->keteranganPeminjam(),
        ];
    }

    /**
     * Foto orangnya bila ada. Tanpa foto, gambar barang pertama: itu yang diambil Toolman dari rak, dan lebih berguna daripada inisial.
     *
     * @param  Collection<int, BorrowingItem>  $barang  yang berlaku di baris itu, bukan yang ditolak atau sudah selesai
     * @return array{foto: string, kotak: bool}
     */
    protected function gambar(User $peminjam, Collection $barang): array
    {
        $item = $barang->first()?->catalogItem;

        return $peminjam->getFilamentAvatarUrl() !== null || $item === null
            ? ['foto' => filament()->getUserAvatarUrl($peminjam), 'kotak' => false]
            : ['foto' => FotoBarang::url($item->coverPhoto, $item), 'kotak' => true];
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
