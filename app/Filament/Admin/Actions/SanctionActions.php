<?php

namespace App\Filament\Admin\Actions;

use App\Filament\Support\Jalankan;
use App\Models\BorrowingSanction;
use App\Models\User;
use App\Services\SanctionService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/** Cabut sanksi, dipakai bersama oleh Meja Toolman dan Profil peminjam. Record-nya siswa. */
class SanctionActions
{
    public static function cabut(): Action
    {
        return Action::make('cabutSanksi')
            ->label('Cabut sanksi')
            ->icon(Heroicon::LockOpen)
            ->button()
            ->outlined()
            ->color('danger')
            ->visible(fn (?User $record): bool => $record !== null
                && Gate::allows('release', BorrowingSanction::class)
                && $record->sanctions()->open()->exists())
            ->modalHeading('Cabut sanksi')
            ->modalDescription(fn (User $record): string => "Semua sanksi {$record->name} yang menunggu atau berjalan dicabut. Siswa langsung bisa meminjam lagi.")
            ->modalWidth(Width::Large)
            ->schema([
                Textarea::make('reason')
                    ->label('Alasan pencabutan')
                    ->markAsRequired()
                    ->rule('required')
                    ->maxLength(1000)
                    ->rows(3)
                    ->validationMessages(['required' => 'Alasan pencabutan wajib diisi.'])
                    ->helperText('Tercatat di riwayat siswa dan audit log.'),
            ])
            ->modalSubmitActionLabel('Cabut sanksi')
            ->action(fn (Action $action, User $record, array $data, SanctionService $sanctions) => Jalankan::aksi(
                $action,
                fn () => $sanctions->releaseAll($record, auth()->user(), $data['reason']),
                'Sanksi dicabut',
                "{$record->name} sudah bisa meminjam lagi.",
            ))
            ->after(fn (Component $livewire) => $livewire->dispatch(BorrowingActions::REFRESH_EVENT));
    }
}
