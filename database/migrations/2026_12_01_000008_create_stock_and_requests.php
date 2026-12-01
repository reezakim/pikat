<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Barang habis pakai: stok, pergerakannya, dan permintaan tanpa tenggat. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('catalog_item_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->nullable()->constrained()->restrictOnDelete();
            $table->integer('quantity')->default(0);
            $table->string('unit');
            // Keterangan kemasan apa adanya, misal "@50 pcs". Tidak pernah dikonversi.
            $table->string('unit_note')->nullable();
            $table->timestamps();
        });
        DB::statement('ALTER TABLE stock_balances ADD CONSTRAINT stock_balances_quantity_check CHECK (quantity >= 0)');

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('catalog_item_id')->constrained()->restrictOnDelete();
            $table->string('type');
            $table->integer('quantity');
            $table->foreignId('borrowing_item_id')->nullable()->unique()->constrained()->restrictOnDelete();
            // Kosong hanya untuk stok awal dari konsol.
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('note')->nullable();
            $table->string('source_reference')->nullable();
            $table->string('acquired_period')->nullable();
            $table->timestamp('created_at');

            $table->index(['catalog_item_id', 'id']);
        });
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_quantity_check CHECK (
            (type = 'initial' AND quantity >= 0) OR (type = 'add' AND quantity > 0)
            OR (type = 'handover' AND quantity < 0) OR (type = 'correction' AND quantity <> 0))");
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_note_check CHECK (type <> 'correction' OR note IS NOT NULL)");
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_actor_check CHECK (type = 'initial' OR created_by IS NOT NULL)");
        DB::statement("ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_handover_check CHECK ((type = 'handover') = (borrowing_item_id IS NOT NULL))");
        // Stok awal dari satu baris sumber hanya dikenakan sekali.
        DB::statement("CREATE UNIQUE INDEX stock_movements_initial_source_unique ON stock_movements (source_reference) WHERE type = 'initial'");

        Schema::table('borrowings', function (Blueprint $table) {
            $table->string('type')->default('loan')->index();
        });
        DB::statement('ALTER TABLE borrowings ALTER COLUMN requested_due_at DROP NOT NULL');
        DB::statement("ALTER TABLE borrowings ADD CONSTRAINT borrowings_type_due_check CHECK (
            (type = 'loan' AND requested_due_at IS NOT NULL)
            OR (type = 'request' AND requested_due_at IS NULL AND approved_due_at IS NULL))");

        Schema::table('catalog_items', function (Blueprint $table) {
            $table->unsignedSmallInteger('max_per_request')->nullable();
            $table->unsignedInteger('low_stock_threshold')->nullable();
        });
        DB::statement('ALTER TABLE catalog_items ADD CONSTRAINT catalog_items_request_limits_check CHECK (
            (max_per_request IS NULL OR max_per_request > 0) AND (low_stock_threshold IS NULL OR low_stock_threshold >= 0))');

        Schema::table('borrowing_items', function (Blueprint $table) {
            $table->integer('quantity_approved')->nullable();
            // Disalin saat diajukan, supaya riwayat tidak berubah bila kemasannya berubah.
            $table->string('unit_note_snapshot')->nullable();
        });
        DB::statement('ALTER TABLE borrowing_items ADD CONSTRAINT borrowing_items_approved_check
            CHECK (quantity_approved IS NULL OR (quantity_approved >= 0 AND quantity_approved <= quantity_requested))');
    }

    /** Berhenti bila sudah ada permintaan tanpa tenggat, supaya datanya tidak hilang diam-diam. */
    public function down(): void
    {
        DB::statement('ALTER TABLE borrowings DROP CONSTRAINT IF EXISTS borrowings_type_due_check');
        DB::statement('ALTER TABLE borrowings ALTER COLUMN requested_due_at SET NOT NULL');
        Schema::table('borrowings', fn (Blueprint $table) => $table->dropColumn('type'));

        DB::statement('ALTER TABLE borrowing_items DROP CONSTRAINT IF EXISTS borrowing_items_approved_check');
        Schema::table('borrowing_items', fn (Blueprint $table) => $table->dropColumn(['quantity_approved', 'unit_note_snapshot']));

        DB::statement('ALTER TABLE catalog_items DROP CONSTRAINT IF EXISTS catalog_items_request_limits_check');
        Schema::table('catalog_items', fn (Blueprint $table) => $table->dropColumn(['max_per_request', 'low_stock_threshold']));

        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_balances');
    }
};
