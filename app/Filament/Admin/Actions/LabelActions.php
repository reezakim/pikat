<?php

namespace App\Filament\Admin\Actions;

use App\Filament\Admin\Resources\AssetResource\Pages\ManageAssets;
use App\Filament\Support\Jalankan;
use App\Models\Asset;
use App\Services\LabelAsetService;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Js;

/** Aksi antrean, cetak stiker QR A4, dan penandaan label pada menu Aset. */
class LabelActions
{
    /** Tombol header di ManageAssets untuk memindai QR aset langsung ke kolom pencarian tabel. */
    public static function scanHeader(): Action
    {
        return Action::make('scanQr')
            ->label('Scan QR')
            ->icon(Heroicon::OutlinedQrCode)
            ->color('gray')
            ->outlined()
            ->visible(fn (): bool => Gate::allows('manageLabels', Asset::class))
            ->extraAttributes(['data-pikat-qr-trigger' => 'manage-assets'])
            ->actionJs('void 0');
    }

    /** Tombol header di ManageAssets untuk menghubungkan HP sebagai pemindai QR nirkabel. */
    public static function hubungkanHpHeader(): Action
    {
        return Action::make('hubungkanHp')
            ->label('Hubungkan HP')
            ->icon(Heroicon::OutlinedDevicePhoneMobile)
            ->color('gray')
            ->outlined()
            ->visible(fn (): bool => Gate::allows('manageLabels', Asset::class))
            ->extraAttributes(['data-pikat-hp-trigger' => 'manage-assets'])
            ->actionJs('void 0');
    }

    /** Tombol header di ManageAssets untuk membuka halaman cetak seluruh antrean label. */
    public static function antreanHeader(): Action
    {
        return Action::make('antreanLabel')
            ->label(fn (): string => 'Antrean label ('.Asset::query()->where('is_active', true)->whereNotNull('label_queued_at')->count().')')
            ->icon(Heroicon::OutlinedQrCode)
            ->color('gray')
            ->outlined()
            ->visible(fn (): bool => Gate::allows('manageLabels', Asset::class))
            ->url(fn (): string => route('admin.aset.cetak-label'), shouldOpenInNewTab: true);
    }

    public static function masukAntrean(): BulkAction
    {
        return BulkAction::make('masukAntreanLabel')
            ->label('Masuk antrean label')
            ->icon(Heroicon::OutlinedQueueList)
            ->color('gray')
            ->visible(fn (): bool => Gate::allows('manageLabels', Asset::class))
            ->deselectRecordsAfterCompletion()
            ->action(function (BulkAction $action, Collection $records, LabelAsetService $layanan): void {
                $jumlah = Jalankan::coba($action, fn (): int => $layanan->masukkanAntrean($records, auth()->user()));

                Notification::make()
                    ->title("{$jumlah} aset masuk antrean label")
                    ->success()
                    ->send();
            });
    }

    public static function cetakLabel(): BulkAction
    {
        return BulkAction::make('cetakLabelA4')
            ->label('Cetak label A4')
            ->icon(Heroicon::OutlinedQrCode)
            ->color('gray')
            ->visible(fn (): bool => Gate::allows('manageLabels', Asset::class))
            ->action(function (BulkAction $action, Collection $records, ManageAssets $livewire): void {
                Gate::authorize('manageLabels', Asset::class);

                if ($records->count() > LabelAsetService::MAKS_CETAK) {
                    Notification::make()
                        ->title('Terlalu banyak aset')
                        ->body('Maksimal '.LabelAsetService::MAKS_CETAK.' aset per sekali cetak. Persempit pilihan terlebih dahulu.')
                        ->danger()
                        ->persistent()
                        ->send();

                    $action->halt();
                }

                $url = route('admin.aset.cetak-label', [
                    'ids' => $records->pluck('id')->implode(','),
                ]);

                $livewire->js('window.open('.Js::from($url).', "_blank", "noopener")');

                Notification::make()
                    ->title('Halaman cetak label dibuka')
                    ->body('Jika tab baru terblokir oleh browser, buka langsung lewat tombol di bawah.')
                    ->actions([
                        Action::make('bukaCetakLabel')
                            ->label('Buka halaman cetak')
                            ->url($url, shouldOpenInNewTab: true),
                    ])
                    ->success()
                    ->send();
            });
    }

    public static function tandaiTerpasang(): BulkAction
    {
        return BulkAction::make('tandaiBerlabel')
            ->label('Tandai sudah berlabel')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('gray')
            ->visible(fn (): bool => Gate::allows('manageLabels', Asset::class))
            ->requiresConfirmation()
            ->modalHeading('Tandai aset sudah berlabel')
            ->modalDescription('Aset terpilih dicatat sudah ditempeli stiker QR dan dikeluarkan dari antrean cetak.')
            ->modalSubmitActionLabel('Tandai sudah berlabel')
            ->deselectRecordsAfterCompletion()
            ->action(function (BulkAction $action, Collection $records, LabelAsetService $layanan): void {
                $jumlah = Jalankan::coba($action, fn (): int => $layanan->tandaiTerpasang($records, auth()->user()));

                Notification::make()
                    ->title("{$jumlah} aset ditandai sudah berlabel")
                    ->success()
                    ->send();
            });
    }
}
