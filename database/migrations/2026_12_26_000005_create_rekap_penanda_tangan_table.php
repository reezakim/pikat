<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Penanda tangan rekap KIR dan KIA. Isinya hanya dari aplikasi, tidak pernah dari kode (repo ini publik). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rekap_penanda_tangan', function (Blueprint $table) {
            $table->id();
            // Lihat App\Enums\PeranPenandaTangan.
            $table->string('peran')->unique();
            $table->string('nama')->nullable();
            $table->string('nip')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        $rows = DB::table('rekap_penanda_tangan')->count();

        if ($rows > 0) {
            throw new RuntimeException("Migrasi dihentikan, data tidak diubah. Ada {$rows} penanda tangan rekap yang akan hilang.");
        }

        Schema::drop('rekap_penanda_tangan');
    }
};
