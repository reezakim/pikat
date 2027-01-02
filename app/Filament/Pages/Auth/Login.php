<?php

namespace App\Filament\Pages\Auth;

use App\Http\Responses\MasukKePanel;
use App\Models\User;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Actions\Action;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Panel;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/** Login memakai nama pengguna, karena akun siswa dibuat manual dan belum tentu punya email. */
class Login extends BaseLogin
{
    protected string $view = 'filament.auth.login';

    public function getMaxWidth(): Width|string|null
    {
        return Width::Full;
    }

    public function getHeading(): string|Htmlable|null
    {
        return filament()->getCurrentPanel()->getId() === 'student' ? 'Masuk untuk meminjam' : 'Masuk sebagai petugas';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return filament()->getCurrentPanel()->getId() === 'student'
            ? 'Masukkan nama pengguna dan kata sandi untuk meminjam alat atau meminta bahan praktik.'
            : 'Masukkan akun petugas untuk mengelola antrean peminjaman, aset, dan stok bengkel.';
    }

    protected function getAuthenticateFormAction(): Action
    {
        return parent::getAuthenticateFormAction()->label('Masuk');
    }

    /** Batas kedua per alamat IP, longgar karena satu lab bisa memakai satu IP. */
    #[Exposed]
    public function authenticate(): ?LoginResponse
    {
        try {
            $this->rateLimit(60, method: 'authenticate-ip');
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return null;
        }

        if (parent::authenticate() === null) {
            return null;
        }

        /** @var User $user */
        $user = Filament::auth()->user();
        $panel = Filament::getCurrentPanel();

        return new MasukKePanel($this->tujuanSetelahMasuk($user->canAccessPanel($panel) ? $panel : $user->panelSendiri()));
    }

    /**
     * Pintu login mana pun menerima akun dari kedua panel. Kaprog punya keduanya, jadi tetap di pintu yang ia pilih;
     * akun lain diarahkan ke panelnya sendiri.
     * Akun diarsipkan tidak punya panel, jadi tetap ditolak dengan pesan yang sama seperti kata sandi salah.
     */
    protected function isUserAllowedToAccessPanel(Authenticatable $user): bool
    {
        return $user instanceof User && $user->panelSendiri() !== null;
    }

    /** Alamat yang dituju sebelum login hanya dipakai bila berada di dalam panel tujuan, supaya tidak ada open redirect. */
    private function tujuanSetelahMasuk(Panel $panel): string
    {
        $beranda = url($panel->getPath());
        $intended = session()->pull('url.intended');

        if (is_string($intended) && ($intended === $beranda || str_starts_with($intended, $beranda.'/') || str_starts_with($intended, $beranda.'?'))) {
            return $intended;
        }

        return $beranda;
    }

    /** Batas 5 kali per menit berlaku per nama pengguna, supaya satu kelas tidak saling mengunci. */
    protected function getRateLimitKey($method, $component = null)
    {
        $username = $method === 'authenticate-ip' ? '' : Str::lower(trim((string) ($this->data['username'] ?? '')));

        return 'login:'.sha1(implode('|', [$method, $username, request()->ip()]));
    }

    /**
     * Tanpa "Ingat saya": komputer lab dipakai bergantian, dan cookie remember bertahan berbulan-bulan.
     * Karena isiannya tidak ada, nilai remember yang dikirim paksa dari browser tidak ikut terbaca.
     */
    #[Unexposed]
    public function form(Schema $schema): Schema
    {
        return $schema->components([$this->getEmailFormComponent(), $this->getPasswordFormComponent()]);
    }

    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('username')
            ->label('Nama pengguna')
            ->required()
            ->autocomplete('username')
            ->autofocus();
    }

    protected function getCredentialsFromFormData(#[SensitiveParameter] array $data): array
    {
        return ['username' => Str::lower(trim($data['username'])), 'password' => $data['password']];
    }

    protected function throwFailureValidationException(): never
    {
        throw ValidationException::withMessages([
            'data.username' => 'Nama pengguna atau kata sandi salah, atau akun ini tidak bisa masuk lewat halaman ini.',
        ]);
    }
}
