<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Foto kerusakan per kasus Tindak Lanjut. Berkasnya di disk privat, tabel ini hanya menyimpan alamatnya. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('follow_up_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('follow_up_id')->index()->constrained()->restrictOnDelete();
            $table->string('path')->unique();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        $photos = DB::table('follow_up_photos')->count();

        if ($photos > 0) {
            throw new RuntimeException("Migrasi dihentikan, data tidak diubah. Ada {$photos} foto kerusakan yang akan kehilangan catatannya.");
        }

        Schema::drop('follow_up_photos');
    }
};
