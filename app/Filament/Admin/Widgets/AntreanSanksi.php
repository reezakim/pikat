<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\BorrowingType;
use App\Filament\Admin\Actions\SanctionActions;
use App\Models\BorrowingSanction;
use App\Models\User;
use App\Support\KataCari;
use App\Support\Waktu;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Satu baris per siswa, karena pencabutan berlaku untuk semua sanksinya yang terbuka. */
class AntreanSanksi extends Antrean
{
    protected function sebutan(): string
    {
        return 'Sanksi';
    }

    protected function nada(): string
    {
        return 'bahaya';
    }

    public function table(Table $table): Table
    {
        $query = User::query()
            ->whereHas('sanctions', fn (Builder $sanctions) => $sanctions->open())
            // Sanksi keterlambatan hanya berasal dari peminjaman alat.
            ->when($this->tipeDipilih() === BorrowingType::Request, fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->tap(fn (Builder $query) => collect(KataCari::pisah($this->cari))->map(KataCari::pola(...))
                ->each(fn (string $like) => $query->where(fn (Builder $query) => $query->where('name', 'ilike', $like)->orWhere('class_name', 'ilike', $like))))
            ->with(['sanctions' => fn ($sanctions) => $sanctions->open()->orderBy('id')
                ->with(['borrowing.items.catalogItem', 'borrowing.items.returnInspection'])])
            ->orderBy('name');

        return $this->siapkan($table, $query, 'Siswa kena sanksi', 'Tidak ada siswa yang kena sanksi', 'Siswa yang terlambat mengembalikan barang muncul di sini.')
            ->recordActions([SanctionActions::cabut()]);
    }

    /** @param  User  $record */
    protected function baris(Model $record): array
    {
        $utama = self::utama($record);

        return [
            ...$this->peminjam($record),
            'foto' => filament()->getUserAvatarUrl($record),
            'catatan' => 'Terlambat: '.$record->sanctions->map(fn (BorrowingSanction $sanction) => $sanction->cause())->implode(', '),
            'lencana' => [['teks' => $utama->statusLabel(), 'warna' => $utama->statusColor()]],
            'waktu' => self::sisa($record),
        ];
    }

    /** Yang berjalan didahulukan, karena itulah yang sedang memblokir. */
    private static function utama(User $record): BorrowingSanction
    {
        return $record->sanctions->first(fn (BorrowingSanction $sanction) => $sanction->isRunning()) ?? $record->sanctions->first();
    }

    private static function sisa(User $record): string
    {
        $sampai = $record->sanctions->max('ends_at');

        return $sampai === null
            ? 'Mulai saat siswa menekan Pinjam'
            : 'Sisa '.Waktu::hitungMundur($sampai).', sampai '.Waktu::tampil($sampai);
    }
}
