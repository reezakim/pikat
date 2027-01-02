<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tracking antrean cetak dan status pemasangan stiker QR per unit aset. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->timestamp('label_queued_at')->nullable()->index();
            $table->timestamp('labeled_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->dropIndex(['label_queued_at']);
            $table->dropIndex(['labeled_at']);
            $table->dropColumn(['label_queued_at', 'labeled_at']);
        });
    }
};
