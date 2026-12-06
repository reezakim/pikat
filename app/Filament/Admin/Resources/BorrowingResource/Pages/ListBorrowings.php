<?php

namespace App\Filament\Admin\Resources\BorrowingResource\Pages;

use App\Enums\BorrowingStatus;
use App\Filament\Admin\Resources\BorrowingResource;
use App\Models\Borrowing;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Database\Eloquent\Builder;

class ListBorrowings extends ListRecords
{
    protected static string $resource = BorrowingResource::class;

    /** @return array<string, Tab> */
    #[Unexposed]
    public function getTabs(): array
    {
        $jumlah = Borrowing::tabCounts();
        $tab = fn (string $label, string $kunci, ?callable $query = null): Tab => Tab::make($label)
            ->badge((string) $jumlah[$kunci])
            ->modifyQueryUsing($query ?? fn (Builder $query): Builder => $query);

        return [
            'semua' => $tab('Semua', 'semua'),
            'persetujuan' => $tab('Perlu persetujuan', 'persetujuan', fn (Builder $query) => $query->where('status', BorrowingStatus::PendingApproval)),
            'siap' => $tab('Siap diambil', 'siap', fn (Builder $query) => $query->where('status', BorrowingStatus::Approved)),
            'dipinjam' => $tab('Sedang dipinjam', 'dipinjam', fn (Builder $query) => $query->where('status', BorrowingStatus::Active)),
            'lewat' => $tab(__('peminjaman.terlambat'), 'lewat', fn (Builder $query) => $query->overdue()),
            'tindak-lanjut' => $tab('Perlu tindak lanjut', 'tindak_lanjut', fn (Builder $query) => $query->needsFollowUp()),
        ];
    }
}
