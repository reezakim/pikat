<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('follow_ups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('borrowing_item_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('asset_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            $table->string('status')->index();
            $table->text('damage_notes');
            $table->string('checkout_condition')->nullable();
            $table->string('return_condition');
            $table->foreignId('forwarded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('forwarded_at')->nullable();
            $table->text('forward_note')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('resolved_condition')->nullable();
            $table->text('closing_reason')->nullable();
            $table->timestamps();

            $table->index(['asset_id', 'status']);
            $table->index(['student_id', 'status']);
        });

        DB::statement("ALTER TABLE follow_ups ADD CONSTRAINT follow_ups_closed_check
            CHECK (status NOT IN ('resolved', 'written_off') OR (resolved_at IS NOT NULL AND resolved_by IS NOT NULL))");
        DB::statement("ALTER TABLE follow_ups ADD CONSTRAINT follow_ups_reason_check
            CHECK (status <> 'written_off' OR closing_reason IS NOT NULL)");

        Schema::create('follow_up_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('follow_up_id')->constrained()->restrictOnDelete();
            $table->foreignId('sender_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at');

            $table->index(['follow_up_id', 'read_at']);
        });

        // Item rusak sebelum fitur tindak lanjut dibuatkan kasus, supaya bisa diteruskan dan ditutup. Tidak ada data yang diubah.
        DB::statement("INSERT INTO follow_ups (borrowing_item_id, asset_id, student_id, status, damage_notes, checkout_condition, return_condition, created_at, updated_at)
            SELECT item.id, item.asset_id, item.borrower_id, 'open', COALESCE(kembali.notes, 'Tanpa catatan'), awal.condition_status,
                COALESCE(kembali.condition_status, 'damaged'), item.updated_at, item.updated_at
            FROM borrowing_items item
            LEFT JOIN inspections awal ON awal.borrowing_item_id = item.id AND awal.inspection_type = 'checkout'
            LEFT JOIN inspections kembali ON kembali.borrowing_item_id = item.id AND kembali.inspection_type = 'return'
            WHERE item.item_status = 'follow_up' AND item.asset_id IS NOT NULL");
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_up_messages');
        Schema::dropIfExists('follow_ups');
    }
};
