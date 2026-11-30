<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('due_extensions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('borrowing_id')->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('previous_due_at');
            $table->timestamp('requested_due_at');
            $table->timestamp('granted_due_at')->nullable();
            $table->text('reason');
            $table->string('status');
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();

            $table->index(['borrowing_id', 'status']);
        });

        DB::statement("CREATE UNIQUE INDEX due_extensions_one_pending_unique ON due_extensions (borrowing_id) WHERE status = 'pending'");
        DB::statement('ALTER TABLE due_extensions ADD CONSTRAINT due_extensions_later_check
            CHECK (requested_due_at > previous_due_at AND (granted_due_at IS NULL OR granted_due_at > previous_due_at))');
        DB::statement("ALTER TABLE due_extensions ADD CONSTRAINT due_extensions_decision_check
            CHECK (status = 'pending' OR (decided_by IS NOT NULL AND decided_at IS NOT NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('due_extensions');
    }
};
