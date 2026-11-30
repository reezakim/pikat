<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->string('name');
            $table->string('code')->nullable()->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('manufacturers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('catalog_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->foreignId('manufacturer_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name');
            $table->text('specification')->nullable();
            $table->string('tracking_mode')->default('individual');
            $table->string('unit')->nullable();
            $table->boolean('is_borrowable')->default(true);
            $table->boolean('is_consumable')->default(false);
            $table->boolean('is_returnable')->default(true);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
        DB::statement('ALTER TABLE catalog_items ADD CONSTRAINT catalog_items_consumable_check CHECK (NOT (is_consumable AND is_returnable))');

        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('catalog_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->string('inventory_number')->unique();
            $table->string('serial_number')->nullable();
            $table->string('condition_status');
            $table->string('operational_status');
            $table->text('notes')->nullable();
            $table->date('acquired_at')->nullable();
            // Teks asli sumber ("2024", "Feb 2026"). Tanggal lengkap tidak dikarang.
            $table->string('acquired_period')->nullable();
            $table->string('source_reference')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['catalog_item_id', 'operational_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assets');
        Schema::dropIfExists('catalog_items');
        Schema::dropIfExists('manufacturers');
        Schema::dropIfExists('locations');
        Schema::dropIfExists('categories');
    }
};
