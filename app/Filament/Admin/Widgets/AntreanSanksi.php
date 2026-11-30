<?php

namespace App\Filament\Admin\Widgets;

use App\Filament\Admin\Actions\SanctionActions;
use App\Models\BorrowingSanction;
use App\Models\User;
use App\Support\Waktu;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Satu baris per siswa, karena pencabutan berlaku untuk semua sanksinya yang terbuka. */
class AntreanSanksi extends Antrean
{
    public function table(Table $table): Table
    {
        $like = '%'.addcslashes(trim((string) $this->cari), '%_\\').'%';

        $query = User::query()
            ->whereHas('sanctions', fn (Builder $sanctions) => $sanctions->open())
            ->where(fn (Builder $query) => $query->where('name', 'ilike', $like)->orWhere('class_name', 'ilike', $like))
            ->with(['sanctions' => fn ($sanctions) => $sanctions->open()->orderBy('id')
                ->with(['borrowing.items.catalogItem', 'borrowing.items.returnInspection'])])
            ->orderBy('name');

        return $this->siapkan($table, $query, 'Siswa kena sanksi', 'Tidak ada siswa yang kena sanksi', 'Siswa yang terlambat mengembalikan barang muncul di sini.')
            ->columns($this->kolom(
                ImageColumn::make('foto')->state(fn (User $record): string => filament()->getUserAvatarUrl($record)),
                TextColumn::make('name'),
                TextColumn::make('class_name')->placeholder('Kelas belum diisi'),
                [
                    TextColumn::make('sebab')
                        ->state(fn (User $record): string => 'Terlambat: '.$record->sanctions->map(fn (BorrowingSanction $sanction) => $sanction->cause())->implode(', '))
                        ->wrap(),
                ],
                TextColumn::make('sisa')->state(fn (User $record): string => self::sisa($record))->color('gray')->wrap(),
                TextColumn::make('keadaan')
                    ->state(fn (User $record): string => self::utama($record)->statusLabel())
                    ->color(fn (User $record): string => self::utama($record)->statusColor()),
            ))
            ->recordActions([SanctionActions::cabut()]);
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
