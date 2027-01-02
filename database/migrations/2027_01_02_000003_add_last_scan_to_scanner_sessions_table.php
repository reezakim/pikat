<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scanner_sessions', function (Blueprint $table) {
            $table->unsignedBigInteger('last_scan_seq')->default(0)->after('last_seen_at');
            $table->string('last_scan_code', 64)->nullable()->after('last_scan_seq');
            $table->timestamp('last_scan_at')->nullable()->after('last_scan_code');
        });
    }

    public function down(): void
    {
        Schema::table('scanner_sessions', function (Blueprint $table) {
            $table->dropColumn(['last_scan_seq', 'last_scan_code', 'last_scan_at']);
        });
    }
};
