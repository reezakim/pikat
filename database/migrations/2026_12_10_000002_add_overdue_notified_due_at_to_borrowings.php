<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Waktu kembali yang sudah diberitahukan ke Toolman sebagai "lewat waktu kembali" (pikat:periksa-terlambat).
 * Penjadwal yang berjalan berulang tidak mengirim ulang. Bila waktu kembali berubah, keterlambatan berikutnya
 * diberitahukan lagi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('borrowings', function (Blueprint $table) {
            $table->timestamp('overdue_notified_due_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('borrowings', function (Blueprint $table) {
            $table->dropColumn('overdue_notified_due_at');
        });
    }
};
