<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('borrowing_sanctions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('borrowing_id')->constrained()->restrictOnDelete();
            $table->string('reason');
            $table->timestamp('triggered_at');
            // Kosong = menunggu. Terisi saat siswa menekan Pinjam atau Minta.
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->foreignId('released_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('released_at')->nullable();
            $table->text('release_reason')->nullable();
            $table->timestamps();

            // Satu keterlambatan per transaksi, supaya pencatatan aman diulang.
            $table->unique(['borrowing_id', 'reason']);
            $table->index(['user_id', 'released_at']);
        });

        DB::statement('ALTER TABLE borrowing_sanctions ADD CONSTRAINT borrowing_sanctions_window_check
            CHECK ((starts_at IS NULL AND ends_at IS NULL) OR ends_at > starts_at)');
        DB::statement('ALTER TABLE borrowing_sanctions ADD CONSTRAINT borrowing_sanctions_release_check
            CHECK (released_at IS NULL OR (released_by IS NOT NULL AND release_reason IS NOT NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('borrowing_sanctions');
    }
};
