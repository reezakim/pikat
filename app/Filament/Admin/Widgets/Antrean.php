<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Actions\BorrowingActions;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\On;
use Livewire\Attributes\Reactive;

abstract class Antrean extends TableWidget
{
    protected static bool $isLazy = false;

    protected static bool $isDiscovered = false;

    /** Memuat elemen polling di luar tabel (lihat view-nya). */
    protected string $view = 'filament.admin.widgets.antrean';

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
    }

    protected function siapkan(Table $table, Builder $query, string $judul, string $kosong, string $saran): Table
    {
        $jumlah = (clone $query)->count();
        $mencari = filled($this->cari);

        return $table
            ->query($query)
            ->heading("{$judul} ({$jumlah})")
            ->paginated([10])
            ->defaultPaginationPageOption(10)
            ->emptyStateIcon($mencari ? Heroicon::OutlinedMagnifyingGlass : Heroicon::OutlinedCheckCircle)
            ->emptyStateHeading($mencari ? 'Tidak ada yang cocok' : $kosong)
            ->emptyStateDescription($mencari ? 'Coba nama siswa, nomor inventaris, atau nama barang lain.' : $saran);
    }

    /**
     * @param  array<int, TextColumn>  $barang
     * @return array<int, Split>
     */
    protected function kolom(ImageColumn $foto, TextColumn $nama, TextColumn $kelas, array $barang, TextColumn $tenggat, TextColumn $status): array
    {
        return [
            Split::make([
                $foto->circular()->imageSize(48)->grow(false),
                Stack::make([$nama->weight(FontWeight::SemiBold), $kelas->color('gray')])->space(1),
                Stack::make($barang)->space(1),
                Stack::make([
                    $tenggat->icon(Heroicon::OutlinedClock)->iconPosition(IconPosition::Before),
                    $status->badge(),
                ])->space(2),
            ])->from('2xl'),
        ];
    }
}
