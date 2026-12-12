<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ruang demo sekali pakai (P35). Hanya terisi di server demo (PIKAT_FITUR_DEMO). Di server lain tabelnya kosong dan
 * users.demo_room_id selalu null: akun biasa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demo_rooms', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 8)->unique();
            $table->timestamp('created_at');
            $table->timestamp('last_active_at')->index();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('demo_room_id')->nullable()->index()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('demo_room_id'));
        Schema::dropIfExists('demo_rooms');
    }
};
