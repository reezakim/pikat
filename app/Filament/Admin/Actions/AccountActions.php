<?php

namespace App\Filament\Admin\Actions;

use App\Filament\Admin\Resources\UserResource;
use App\Filament\Admin\Resources\UserResource\Pages\ViewUser;
use App\Filament\Support\Jalankan;
use App\Models\User;
use App\Services\AccountHistory;
use App\Services\AccountManager;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Component;

/** Hapus akun, dipakai bersama oleh daftar Pengguna dan Profil siswa. Aturannya ditegakkan AccountManager. */
class AccountActions
{
    public static function hapus(): Action
    {
        return Action::make('hapus')
            ->label('Hapus')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn (?User $record): bool => $record !== null && Gate::allows('offerDelete', $record))
            ->disabled(fn (?User $record, AccountHistory $history): bool => $record !== null && $history->shown($record))
            ->tooltip(fn (?User $record, AccountHistory $history): ?string => $record !== null && $history->shown($record)
                ? AccountHistory::BLOCKED
                : null)
            ->modalHeading('Hapus akun')
            ->modalDescription('Akun dihapus permanen dan tidak bisa dikembalikan.')
            ->modalWidth(Width::Large)
            ->schema(fn (User $record): array => [
                TextEntry::make('nama_akun')->label('Nama')->state($record->name),
                TextEntry::make('pengguna_akun')->label('Nama pengguna')->state($record->username),
                TextEntry::make('peran_akun')->label('Peran')->state($record->role->name->getLabel()),
                TextInput::make('konfirmasi')
                    ->label('Ketik ulang nama pengguna')
                    ->required()
                    ->rule(Rule::in([$record->username]))
                    ->validationMessages(['in' => 'Nama pengguna tidak sama.'])
                    ->autocomplete(false)
                    ->extraInputAttributes(['autocapitalize' => 'none', 'spellcheck' => 'false'])
                    ->live(debounce: 300),
            ])
            ->modalSubmitActionLabel('Hapus akun')
            // Hanya kenyamanan. Aturan isian di atas tetap diperiksa di server.
            ->modalSubmitAction(fn (Action $action, User $record, Component $livewire): Action => $action->disabled(
                fn (): bool => (collect($livewire->mountedActions)->last()['data']['konfirmasi'] ?? null) !== $record->username,
            ))
            ->action(function (Action $action, User $record, AccountManager $accounts, Component $livewire): void {
                Jalankan::aksi(
                    $action,
                    fn () => $accounts->delete($record, auth()->user()),
                    'Akun dihapus',
                    "{$record->name} ({$record->username}) sudah dihapus.",
                );

                if ($livewire instanceof ViewUser) {
                    $livewire->redirect(UserResource::getUrl());
                }
            });
    }
}
