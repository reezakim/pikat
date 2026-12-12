<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tur satu cerita (P36): status tur per ruang demo, dan catatan tur di respons survei.
 *
 * Id pengajuan tur sengaja tanpa foreign key: demo_rooms tidak boleh ikut tersentuh TRUNCATE borrowings saat
 * pikat:reset di server mana pun. Nilainya hilang bersama ruangnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('demo_rooms', function (Blueprint $table) {
            $table->string('tur_status', 10)->default('baru');
            $table->string('tur_langkah', 40)->nullable();
            $table->string('tur_bab', 40)->nullable();
            $table->unsignedBigInteger('tur_pinjaman_id')->nullable();
            $table->unsignedBigInteger('tur_permintaan_id')->nullable();
            $table->timestamp('tur_mulai_at')->nullable();
            $table->timestamp('tur_selesai_at')->nullable();
        });
        DB::statement("ALTER TABLE demo_rooms ADD CONSTRAINT demo_rooms_tur_status_check CHECK (tur_status IN ('baru', 'jalan', 'keluar', 'selesai'))");

        Schema::table('survey_responses', function (Blueprint $table) {
            $table->string('tur_bab', 40)->nullable();
            $table->boolean('tur_selesai')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('survey_responses', fn (Blueprint $table) => $table->dropColumn(['tur_bab', 'tur_selesai']));
        DB::statement('ALTER TABLE demo_rooms DROP CONSTRAINT demo_rooms_tur_status_check');
        Schema::table('demo_rooms', fn (Blueprint $table) => $table->dropColumn([
            'tur_status', 'tur_langkah', 'tur_bab', 'tur_pinjaman_id', 'tur_permintaan_id', 'tur_mulai_at', 'tur_selesai_at',
        ]));
    }
};
