<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Peran Guru untuk server yang sudah berjalan, karena di sana seeder tidak dijalankan.
 *
 * Database kosong dilewati: semua peran dibuat pikat:setup atau seeder.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('roles')->doesntExist()) {
            return;
        }

        DB::table('roles')->insertOrIgnore([
            'name' => 'teacher', 'description' => 'Guru', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        $akun = DB::table('users')->join('roles', 'roles.id', '=', 'users.role_id')->where('roles.name', 'teacher')->count();

        if ($akun > 0) {
            throw new RuntimeException("Migrasi turun dibatalkan: masih ada {$akun} akun Guru, termasuk yang diarsipkan. Ubah peran atau hapus akunnya dulu.");
        }

        DB::table('roles')->where('name', 'teacher')->delete();
    }
};
