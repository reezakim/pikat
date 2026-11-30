<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photos', function (Blueprint $table) {
            $table->id();
            $table->string('disk');
            $table->string('path')->unique();
            $table->string('caption')->nullable();
            // Terisi = foto templat model. Kosong = foto khusus satu aset.
            $table->foreignId('catalog_item_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::table('catalog_items', function (Blueprint $table) {
            $table->foreignId('photo_id')->nullable()->constrained()->restrictOnDelete();
        });

        Schema::table('assets', function (Blueprint $table) {
            $table->foreignId('photo_id')->nullable()->index()->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('assets', fn (Blueprint $table) => $table->dropConstrainedForeignId('photo_id'));
        Schema::table('catalog_items', fn (Blueprint $table) => $table->dropConstrainedForeignId('photo_id'));
        Schema::dropIfExists('photos');
    }
};
