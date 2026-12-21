<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengenalan siswa (P37): kapan sambutan dan tur petunjuk selesai atau dilewati. Null = belum, jadi siswa yang sudah ada
 * melihat pengenalan satu kali di login berikutnya. Hanya menambah kolom kosong; data lain tidak disentuh.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('pengenalan_dilihat_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('pengenalan_dilihat_at'));
    }
};
