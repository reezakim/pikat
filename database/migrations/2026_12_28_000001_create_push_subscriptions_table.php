<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Perangkat yang menyalakan notifikasi HP (P48). Bisa didaftarkan ulang dari HP, jadi migrasi turun tidak ditahan. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Isi cookie httpOnly di perangkat itu (App\Support\Push::COOKIE).
            $table->uuid('perangkat')->unique();
            $table->text('endpoint');
            $table->char('endpoint_hash', 64)->unique();
            // Terenkripsi, jadi lebih panjang dari kuncinya.
            $table->text('p256dh');
            $table->text('auth');
            $table->string('nama_perangkat', 60);
            $table->timestamp('last_success_at')->nullable();
            $table->timestamps();

            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
    }
};
