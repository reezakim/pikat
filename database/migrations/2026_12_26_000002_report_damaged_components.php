<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** P42-C: kelengkapan yang rusak dilaporkan ke Kaprog, dengan dugaan penyebab dan keterangan siswa di kasusnya. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('follow_ups', function (Blueprint $table) {
            $table->string('suspected_cause')->nullable();
            $table->text('student_statement')->nullable();
        });
        DB::statement("ALTER TABLE follow_ups ADD CONSTRAINT follow_ups_cause_check
            CHECK (suspected_cause IN ('usage', 'worn_out', 'unclear'))");

        // Diisi saat asetnya layak lagi dan penggantinya sudah ada.
        Schema::table('borrowing_components', fn (Blueprint $table) => $table->timestamp('replaced_at')->nullable());
        $this->checks("'pending', 'matched', 'pending_verification', 'damaged', 'missing_confirmed', 'damaged_confirmed'", "'missing_confirmed', 'damaged_confirmed'");
        DB::statement("ALTER TABLE borrowing_components ADD CONSTRAINT borrowing_components_replaced_check
            CHECK (replaced_at IS NULL OR verification_status = 'damaged_confirmed')");
    }

    public function down(): void
    {
        $reported = DB::table('borrowing_components')->where('verification_status', 'damaged_confirmed')->count();

        if ($reported > 0) {
            throw new RuntimeException("Migrasi dihentikan, data tidak diubah. Ada {$reported} kelengkapan yang sudah dilaporkan rusak ke Kaprog, dan versi lama tidak bisa menyimpannya.");
        }

        DB::statement('ALTER TABLE borrowing_components DROP CONSTRAINT borrowing_components_replaced_check');
        $this->checks("'pending', 'matched', 'pending_verification', 'damaged', 'missing_confirmed'", "'missing_confirmed'");
        Schema::table('borrowing_components', fn (Blueprint $table) => $table->dropColumn('replaced_at'));
        DB::statement('ALTER TABLE follow_ups DROP CONSTRAINT follow_ups_cause_check');
        Schema::table('follow_ups', fn (Blueprint $table) => $table->dropColumn(['suspected_cause', 'student_statement']));
    }

    /** Status yang boleh, dan status tertutup yang wajib punya pelaku, waktu, dan catatan. */
    private function checks(string $statuses, string $closed): void
    {
        DB::statement('ALTER TABLE borrowing_components DROP CONSTRAINT borrowing_components_status_check, DROP CONSTRAINT borrowing_components_closed_check');
        DB::statement("ALTER TABLE borrowing_components ADD CONSTRAINT borrowing_components_status_check CHECK (verification_status IN ({$statuses}))");
        DB::statement("ALTER TABLE borrowing_components ADD CONSTRAINT borrowing_components_closed_check
            CHECK (verification_status NOT IN ({$closed}) OR (resolved_by IS NOT NULL AND resolved_at IS NOT NULL AND notes IS NOT NULL))");
    }
};
