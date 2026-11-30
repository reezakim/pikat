<?php

namespace App\Console\Commands;

use App\Enums\RoleName;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Menyiapkan instalasi kosong: empat peran dan satu admin. Aman diulang dan aman di production.
 *
 * Sengaja tanpa argumen, opsi, atau env untuk kata sandi, supaya tidak tertinggal di riwayat shell atau log.
 */
class PikatSetup extends Command
{
    private const MIN_PASSWORD = 12;

    private const MAX_PASSWORD = 72;

    protected $signature = 'pikat:setup';

    protected $description = 'Buat peran dan admin pertama (interaktif, tanpa data demo)';

    public function handle(AuditLogger $audit): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Perintah ini harus dijalankan secara interaktif.');

            return self::FAILURE;
        }

        $this->createRoles($audit);

        if ($this->adminExists()) {
            $this->info('Admin sudah ada. Tidak ada akun yang dibuat.');

            return self::SUCCESS;
        }

        $name = trim((string) $this->ask('Nama lengkap admin'));

        if ($name === '' || mb_strlen($name) > 255) {
            return $this->fails('Nama wajib diisi, maksimal 255 karakter.');
        }

        $username = Str::lower(trim((string) $this->ask('Nama pengguna admin')));

        if (preg_match('/\A[a-z0-9._-]{1,50}\z/', $username) !== 1) {
            return $this->fails('Nama pengguna hanya boleh berisi huruf, angka, titik, dan garis, maksimal 50 karakter.');
        }

        if (User::where('username', $username)->exists()) {
            return $this->fails('Nama pengguna itu sudah ada. Tidak ada akun yang dibuat.');
        }

        // Tanpa fallback: bila terminal tidak bisa menyembunyikan masukan, perintah berhenti.
        $password = (string) $this->secret('Kata sandi (minimal '.self::MIN_PASSWORD.' karakter)', false);

        if (mb_strlen($password) < self::MIN_PASSWORD || strlen($password) > self::MAX_PASSWORD) {
            return $this->fails('Kata sandi minimal '.self::MIN_PASSWORD.' dan maksimal '.self::MAX_PASSWORD.' karakter.');
        }

        if (! hash_equals($password, (string) $this->secret('Ulangi kata sandi', false))) {
            return $this->fails('Kata sandi tidak sama.');
        }

        try {
            $created = DB::transaction(function () use ($audit, $name, $username, $password): bool {
                // Dua setup bersamaan tidak membuat dua admin.
                $role = Role::query()->where('name', RoleName::Admin)->lockForUpdate()->firstOrFail();

                if ($this->adminExists()) {
                    return false;
                }

                $user = User::create(['role_id' => $role->id, 'name' => $name, 'username' => $username, 'password' => $password]);
                $audit->record('setup.admin_created', $user, null, null, $user->only(['role_id', 'name', 'username', 'is_active']));

                return true;
            });
        } catch (UniqueConstraintViolationException) {
            return $this->fails('Nama pengguna itu sudah ada. Tidak ada akun yang dibuat.');
        }

        $this->info($created ? "Admin {$username} dibuat. Masuk lewat /admin." : 'Admin sudah ada. Tidak ada akun yang dibuat.');

        return self::SUCCESS;
    }

    private function createRoles(AuditLogger $audit): void
    {
        foreach (RoleName::cases() as $name) {
            $role = Role::firstOrCreate(['name' => $name], ['description' => $name->getLabel()]);

            if ($role->wasRecentlyCreated) {
                $audit->record('setup.role_created', $role, null, null, ['name' => $name->value]);
            }
        }
    }

    private function adminExists(): bool
    {
        return User::query()->whereRelation('role', 'name', RoleName::Admin->value)->exists();
    }

    private function fails(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }
}
