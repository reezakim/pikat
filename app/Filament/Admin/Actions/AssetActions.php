<?php

namespace App\Filament\Admin\Actions;

use App\Enums\ConditionStatus;
use App\Filament\Support\Jalankan;
use App\Models\Asset;
use App\Services\AssetRegistry;
use App\Support\Ringkas;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/** Verifikasi fisik aset, dipakai menu Aset dan Meja Toolman. Record-nya Asset. */
class AssetActions
{
    public static function verifikasi(): Action
    {
        return Action::make('verifikasi')
            ->label('Verifikasi')
            ->icon(Heroicon::OutlinedClipboardDocumentCheck)
            ->visible(fn (?Asset $record): bool => (bool) $record?->needs_verification && Gate::allows('update', $record))
            ->modalHeading(fn (Asset $record): string => "Verifikasi {$record->inventory_number}")
            ->modalDescription(fn (Asset $record): string => Ringkas::lengkap($record->catalogItem).". Kondisi tercatat: {$record->condition_status->getLabel()}. "
                .'Pilih kondisi sesuai pemeriksaan fisik.')
            ->modalWidth(Width::Large)
            ->schema([
                Radio::make('condition')->label('Kondisi fisik sekarang')->required()
                    ->options(collect(AssetRegistry::VERIFIED_CONDITIONS)
                        ->mapWithKeys(fn (ConditionStatus $condition): array => [$condition->value => $condition->getLabel()])->all())
                    ->validationMessages(['required' => 'Pilih kondisi.'])
                    ->helperText('Unit rusak berat tetap tidak bisa dipinjam.'),
                Textarea::make('note')->label('Catatan (opsional)')->maxLength(1000)->rows(3)
                    ->helperText('Ditambahkan di bawah catatan aset yang sudah ada.'),
            ])
            ->modalSubmitActionLabel('Verifikasi')
            ->action(fn (Action $action, Asset $record, array $data, AssetRegistry $registry) => Jalankan::aksi(
                $action,
                fn () => $registry->verify($record, auth()->user(), ConditionStatus::from($data['condition']), $data['note'] ?? null),
                'Aset diverifikasi',
            ))
            ->after(fn (Component $livewire) => $livewire->dispatch(BorrowingActions::REFRESH_EVENT));
    }
}
