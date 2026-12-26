<?php

namespace App\Filament\Admin\Actions;

use App\Filament\Support\Jalankan;
use App\Models\CatalogItem;
use App\Services\StudentAccess;
use Filament\Actions\BulkAction;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/** Aksi massal Buka dan Tutup untuk siswa di menu Katalog. Wewenangnya diperiksa lagi di StudentAccess. */
class IzinSiswaMassal
{
    public static function buka(): BulkAction
    {
        return self::buat('bukaUntukSiswa', true)
            ->label('Buka untuk siswa')
            ->icon(Heroicon::OutlinedLockOpen)
            ->modalDescription('Siswa bisa melihat dan mengajukan jenis yang dipilih. Jenis yang diarsipkan tetap tidak tampil. Kelengkapan setiap jenis harus sudah diisi.');
    }

    public static function tutup(): BulkAction
    {
        return self::buat('tutupUntukSiswa', false)
            ->label('Tutup untuk siswa')
            ->icon(Heroicon::OutlinedLockClosed)
            ->modalDescription('Jenis yang dipilih hilang dari katalog siswa. Pinjaman dan permintaan yang sudah berjalan tetap diproses sampai selesai.');
    }

    private static function buat(string $name, bool $open): BulkAction
    {
        return BulkAction::make($name)
            ->color('gray')
            ->visible(fn (): bool => Gate::allows('update', CatalogItem::class))
            ->requiresConfirmation()
            ->modalHeading(fn (Collection $records): string => ($open ? 'Buka' : 'Tutup')." {$records->count()} jenis untuk siswa")
            ->modalSubmitActionLabel($open ? 'Buka' : 'Tutup')
            ->deselectRecordsAfterCompletion()
            ->action(function (BulkAction $action, Collection $records, StudentAccess $access) use ($open): void {
                $ids = $records->map(fn (CatalogItem $record): int => $record->id)->values()->all();

                Jalankan::aksi(
                    $action,
                    fn () => $access->set($ids, $open, auth()->user()),
                    $open ? 'Jenis dibuka untuk siswa' : 'Jenis ditutup untuk siswa',
                );
            });
    }
}
