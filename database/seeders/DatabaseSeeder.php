<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\Role;
use App\Models\User;
use App\Services\DemoAssetSource;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Seeder demo tidak boleh dijalankan di production.');
        }

        foreach (RoleName::cases() as $role) {
            Role::firstOrCreate(['name' => $role], ['description' => $role->getLabel()]);
        }

        $accounts = [
            ['admin', 'Admin Demo', RoleName::Admin, null],
            ['toolman', 'Toolman Demo', RoleName::Toolman, null],
            ['kaprog', 'Kaprog Demo', RoleName::Kaprog, null],
            ['guru', 'Guru Demo', RoleName::Teacher, null],
            ['siswa', 'Siswa Demo', RoleName::Student, 'Kelas Demo'],
        ];

        foreach ($accounts as [$username, $name, $role, $className]) {
            if (User::where('username', $username)->exists()) {
                $this->command?->line("Akun {$username} sudah ada, kata sandi tidak diubah.");

                continue;
            }

            $configured = config("pikat.seed_passwords.{$username}");

            if (filled($configured) && mb_strlen($configured) < 12) {
                throw new RuntimeException("Kata sandi untuk {$username} di .env kurang dari 12 karakter.");
            }

            $password = filled($configured) ? $configured : Str::password(16, symbols: false);

            // Kata sandinya tertulis di .env atau di layar, jadi wajib diganti saat pertama masuk.
            (new User)->fill([
                'role_id' => Role::idFor($role),
                'name' => $name,
                'username' => $username,
                'password' => $password,
                'class_name' => $className,
            ])->forceFill(['must_change_password' => true])->save();

            $this->command?->line(filled($configured)
                ? "Akun {$username}: kata sandi dari .env."
                : "Akun {$username}: {$password}   (ditampilkan sekali, simpan sekarang)");
        }

        $count = app(DemoAssetSource::class)->sync();
        $this->command?->line("{$count} aset demo siap.");
    }
}
