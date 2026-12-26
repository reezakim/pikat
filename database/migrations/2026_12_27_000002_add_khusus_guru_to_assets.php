<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Unit yang hanya bisa dipinjam Guru dan Kaprog, walau jenisnya terbuka untuk siswa. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', fn (Blueprint $table) => $table->boolean('khusus_guru')->default(false));
    }

    public function down(): void
    {
        // Tanpa tandanya, unit di jenis yang terbuka langsung tampil ke siswa.
        if (DB::table('assets')->where('khusus_guru', true)->exists()) {
            throw new RuntimeException('Migrasi turun dibatalkan: masih ada unit bertanda Khusus Guru dan Kaprog. Lepas tandanya atau jadikan terpasang tetap dulu.');
        }

        Schema::table('assets', fn (Blueprint $table) => $table->dropColumn('khusus_guru'));
    }
};
