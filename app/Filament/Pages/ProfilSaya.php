<?php

namespace App\Filament\Pages;

use App\Filament\Student\Pages\Katalog;
use App\Filament\Support\FotoProfil;
use App\Filament\Support\Jalankan;
use App\Filament\Support\Pengenalan;
use App\Models\User;
use App\Services\AccountManager;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;

/** Profil sendiri, dipakai kedua panel. Batas isian ditegakkan AccountManager, bukan formulir ini. */
abstract class ProfilSaya extends Page
{
    protected static ?string $title = 'Profil saya';

    protected static ?string $slug = 'profil';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserCircle;

    protected static ?int $navigationSort = 9;

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.profil-saya';

    public function ubahProfilAction(): Action
    {
        return Action::make('ubahProfil')
            ->label('Ubah profil')
            ->icon(Heroicon::PencilSquare)
            ->visible(fn (): bool => ! auth()->user()->must_change_password)
            ->modalHeading('Ubah profil')
            ->modalWidth(Width::Large)
            ->fillForm(fn (): array => auth()->user()->only(['name', 'student_number']))
            ->schema([
                TextInput::make('name')->label('Nama lengkap')->required()->maxLength(255),
                TextInput::make('student_number')->label('NIS')
                    ->visible(fn (): bool => auth()->user()->isStudent())
                    ->rule('regex:/^[0-9]{1,20}$/')
                    ->unique(table: User::class, column: 'student_number', ignorable: fn () => auth()->user())
                    ->validationMessages(['regex' => AccountManager::NIS_FORMAT, 'unique' => AccountManager::NIS_TAKEN]),
                FotoProfil::isian(),
            ])
            ->modalSubmitActionLabel('Simpan')
            ->action(function (Action $action, array $data, AccountManager $accounts): void {
                Jalankan::aksi($action, fn () => $accounts->updateProfile(auth()->user(), $data, auth()->user()), 'Profil disimpan');
                FotoProfil::buangSementara($data['avatar'] ?? null);
            });
    }

    public function gantiSandiAction(): Action
    {
        return Action::make('gantiSandi')
            ->label('Ganti kata sandi')
            ->icon(Heroicon::Key)
            ->outlined()
            ->modalHeading('Ganti kata sandi')
            ->modalWidth(Width::Large)
            ->schema([
                TextInput::make('current_password')->label('Kata sandi lama')->password()->revealable()
                    ->required()->autocomplete('current-password'),
                TextInput::make('password')->label('Kata sandi baru')->password()->revealable()
                    ->required()->minLength(AccountManager::PASSWORD_MIN)->maxLength(AccountManager::PASSWORD_MAX)
                    ->autocomplete('new-password')
                    ->helperText('Minimal '.AccountManager::PASSWORD_MIN.' karakter.'),
                TextInput::make('password_confirmation')->label('Ulangi kata sandi baru')->password()->revealable()
                    ->required()->same('password')
                    ->validationMessages(['same' => 'Kata sandi baru tidak sama.'])
                    ->autocomplete('new-password'),
            ])
            ->modalSubmitActionLabel('Ganti kata sandi')
            ->action(function (Action $action, array $data, AccountManager $accounts): void {
                Jalankan::aksi(
                    $action,
                    fn () => $accounts->changePassword(auth()->user(), $data['current_password'], $data['password'], auth()->user()),
                    'Kata sandi diganti',
                );

                // Sesi ini tetap masuk. Sesi lain keluar karena hash kata sandinya berubah.
                session()->forget('password_hash_'.Filament::getAuthGuard());

                // Pengenalan siswa (P37): tur petunjuk berlanjut di beranda setelah kata sandi diganti.
                if (Pengenalan::tampil(auth()->user())) {
                    $this->redirect(Katalog::getUrl(panel: 'student'));
                }
            });
    }

    protected function getHeaderActions(): array
    {
        return [$this->ubahProfilAction(), $this->gantiSandiAction()];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return ['akun' => auth()->user()];
    }
}
