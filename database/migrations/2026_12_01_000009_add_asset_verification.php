<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Verifikasi fisik aset hasil impor, kunci impor per unit, dan kode kategori untuk nomor inventaris. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->boolean('needs_verification')->default(false);
            // Urutan unit di baris sumbernya. Kosong untuk aset yang tidak berasal dari impor.
            $table->unsignedInteger('source_unit')->nullable();
            $table->index('location_id');
        });
        DB::statement('CREATE INDEX assets_needs_verification_index ON assets (inventory_number) WHERE needs_verification');
        DB::statement('CREATE UNIQUE INDEX assets_source_unit_unique ON assets (source_reference, source_unit) WHERE source_unit IS NOT NULL');

        Schema::table('categories', function (Blueprint $table) {
            $table->string('code', 10)->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('categories', fn (Blueprint $table) => $table->dropColumn('code'));

        DB::statement('DROP INDEX IF EXISTS assets_source_unit_unique');
        DB::statement('DROP INDEX IF EXISTS assets_needs_verification_index');
        Schema::table('assets', function (Blueprint $table) {
            $table->dropIndex(['location_id']);
            $table->dropColumn(['needs_verification', 'source_unit']);
        });
    }
};
