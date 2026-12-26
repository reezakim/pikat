<?php

namespace App\Filament\Admin\Actions;

use App\Filament\Admin\Resources\AssetResource\Pages\ManageAssets;
use App\Filament\Support\Jalankan;
use App\Models\Asset;
use App\Services\AssetRegistry;
use Closure;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

/** Aksi massal penempatan di menu Aset. Aturan dan auditnya ada di AssetRegistry. */
class PlacementActions
{
    public static function bisaDipinjam(): BulkAction
    {
        return self::dasar('bisaDipinjam', 'Jadikan bisa dipinjam', Heroicon::OutlinedLockOpen)
            ->modalDescription('Unit "Terpasang tetap" menjadi "Tersedia". Unit rusak, belum diperiksa, diarsipkan, terikat peminjaman, atau berstatus lain dilewati. Tanda "'.Asset::MARK_VERIFY.'" tidak ikut dilepas.')
            ->schema([
                Radio::make('untuk')->label('Untuk siapa')
                    ->options(['guru' => 'Guru dan Kaprog saja', 'siswa' => 'Siswa juga, bila jenisnya dibuka'])
                    ->default('guru')
                    ->required(),
            ])
            ->action(self::jalankan(fn (AssetRegistry $registry, array $ids, array $data): array => $registry->makeBorrowable($ids, $data['untuk'] !== 'siswa', auth()->user())));
    }

    public static function terpasangTetap(): BulkAction
    {
        return self::dasar('terpasangTetap', 'Jadikan terpasang tetap', Heroicon::OutlinedMapPin)
            ->requiresConfirmation()
            ->modalDescription('Unit "Tersedia" menjadi "Terpasang tetap" dan tidak bisa dipinjam siapa pun. Unit yang terikat peminjaman atau berstatus lain dilewati.')
            ->action(self::jalankan(fn (AssetRegistry $registry, array $ids): array => $registry->makePermanent($ids, auth()->user())));
    }

    private static function dasar(string $nama, string $label, Heroicon $ikon): BulkAction
    {
        return BulkAction::make($nama)->label($label)->icon($ikon)->color('gray')
            ->visible(fn (): bool => (bool) auth()->user()?->can('changePlacement', Asset::class))
            ->modalHeading($label)
            ->modalSubmitActionLabel('Terapkan')
            ->deselectRecordsAfterCompletion();
    }

    private static function jalankan(Closure $layanan): Closure
    {
        return function (BulkAction $action, Collection $records, array $data, AssetRegistry $registry, ManageAssets $livewire) use ($layanan): void {
            $hasil = Jalankan::coba($action, fn (): array => $layanan($registry, $records->modelKeys(), $data));
            $dilewati = array_sum($hasil['skipped']);

            Notification::make()
                ->title("{$hasil['changed']} unit diubah".($dilewati === 0 ? '' : ", {$dilewati} dilewati"))
                ->body(collect($hasil['skipped'])->map(fn (int $jumlah, string $sebab): string => "{$sebab}: {$jumlah}")->implode('. ') ?: null)
                ->status($hasil['changed'] === 0 ? 'warning' : 'success')
                ->persistent()
                ->send();

            $livewire->hitungUlangTab();
        };
    }
}
