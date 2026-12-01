<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Akun nonaktif menjadi akun arsip, supaya hanya ada satu mekanisme. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('archived_at')->nullable()->index();
            // Pelakunya tetap tercatat di audit log bila akunnya kelak dihapus.
            $table->foreignId('archived_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('archive_reason')->nullable();
        });

        // Waktu nonaktifnya tidak tercatat, jadi dipakai waktu migrasi dan dijelaskan di alasannya.
        DB::table('users')->where('is_active', false)->update([
            'archived_at' => now(),
            'archive_reason' => 'Nonaktif sebelum fitur arsip. Waktunya adalah waktu pemindahan data.',
        ]);

        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_active'));
    }

    /** Akun arsip kembali menjadi nonaktif. Pelaku dan alasannya hanya tersisa di audit log. */
    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->boolean('is_active')->default(true));

        DB::table('users')->whereNotNull('archived_at')->update(['is_active' => false]);

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('archived_by');
            $table->dropColumn(['archived_at', 'archive_reason']);
        });
    }
};
