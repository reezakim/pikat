<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('borrowings', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_number')->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->text('purpose');
            $table->timestamp('requested_at');
            $table->timestamp('requested_due_at');
            $table->timestamp('approved_due_at')->nullable();
            $table->string('status');
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();

            $table->index(['status', 'approved_due_at']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('borrowing_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('borrowing_id')->constrained()->restrictOnDelete();
            $table->foreignId('catalog_item_id')->constrained()->restrictOnDelete();
            $table->string('tracking_mode_snapshot');
            $table->foreignId('asset_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('quantity_requested', 12, 2)->default(1);
            $table->decimal('quantity_issued', 12, 2)->default(0);
            $table->decimal('quantity_returned', 12, 2)->default(0);
            $table->decimal('quantity_consumed', 12, 2)->default(0);
            $table->string('unit_snapshot')->nullable();
            $table->string('item_status');
            $table->timestamps();

            $table->index(['borrowing_id', 'item_status']);
            $table->index(['catalog_item_id', 'item_status']);
        });

        // Satu aset paling banyak satu alokasi aktif.
        DB::statement("CREATE UNIQUE INDEX borrowing_items_active_asset_unique ON borrowing_items (asset_id)
            WHERE asset_id IS NOT NULL AND item_status IN ('approved', 'issued', 'return_received', 'inspection_pending')");

        // asset_id wajib terisi mulai approved untuk barang individual.
        DB::statement("ALTER TABLE borrowing_items ADD CONSTRAINT borrowing_items_asset_required_check
            CHECK (tracking_mode_snapshot <> 'individual' OR asset_id IS NOT NULL OR item_status IN ('requested', 'rejected', 'cancelled'))");

        DB::statement("ALTER TABLE borrowing_items ADD CONSTRAINT borrowing_items_individual_quantity_check
            CHECK (tracking_mode_snapshot <> 'individual' OR quantity_requested = 1)");

        DB::statement('ALTER TABLE borrowing_items ADD CONSTRAINT borrowing_items_returned_check
            CHECK (quantity_returned + quantity_consumed <= quantity_issued)');

        Schema::create('approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('borrowing_id')->constrained()->restrictOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->string('decision');
            $table->text('reason')->nullable();
            $table->timestamp('decided_at');
            $table->timestamps();
        });

        Schema::create('inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('borrowing_item_id')->constrained()->restrictOnDelete();
            $table->string('inspection_type');
            // Penerima fisik dan pemeriksa bisa orang yang berbeda.
            $table->foreignId('received_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('inspected_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('overall_result')->nullable();
            $table->string('condition_status')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            // Satu catatan serah-terima dan satu catatan pengembalian per item.
            $table->unique(['borrowing_item_id', 'inspection_type']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('action')->index();
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->jsonb('before_data')->nullable();
            $table->jsonb('after_data')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at');

            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('inspections');
        Schema::dropIfExists('approvals');
        Schema::dropIfExists('borrowing_items');
        Schema::dropIfExists('borrowings');
    }
};
