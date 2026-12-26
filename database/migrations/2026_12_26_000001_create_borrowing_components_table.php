<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** P42: kelengkapan alat dicatat saat diserahkan dan dicek saat kembali. Pinjaman yang sudah berjalan tidak diberi catatan. */
return new class extends Migration
{
    public function up(): void
    {
        // null = belum diisi, [] = memang tanpa kelengkapan, selain itu daftar {nama, jumlah}.
        Schema::table('catalog_items', fn (Blueprint $table) => $table->jsonb('kelengkapan')->nullable());

        Schema::create('borrowing_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('borrowing_item_id')->constrained()->restrictOnDelete();
            $table->string('component_name_snapshot', 100);
            $table->unsignedInteger('required_quantity');
            $table->unsignedInteger('issued_quantity');
            $table->unsignedInteger('returned_quantity')->default(0);
            $table->string('verification_status')->default('pending')->index();
            $table->text('notes')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->unique(['borrowing_item_id', 'component_name_snapshot']);
        });

        DB::statement('ALTER TABLE borrowing_components ADD CONSTRAINT borrowing_components_quantity_check
            CHECK (required_quantity >= 0 AND returned_quantity >= 0 AND returned_quantity <= issued_quantity)');
        DB::statement("ALTER TABLE borrowing_components ADD CONSTRAINT borrowing_components_status_check
            CHECK (verification_status IN ('pending', 'matched', 'pending_verification', 'damaged', 'missing_confirmed'))");
        DB::statement("ALTER TABLE borrowing_components ADD CONSTRAINT borrowing_components_closed_check
            CHECK (verification_status <> 'missing_confirmed' OR (resolved_by IS NOT NULL AND resolved_at IS NOT NULL AND notes IS NOT NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('borrowing_components');
        Schema::table('catalog_items', fn (Blueprint $table) => $table->dropColumn('kelengkapan'));
    }
};
