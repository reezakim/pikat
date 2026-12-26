<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Data lokasi untuk rekap KIR dan KIA. Kosong berarti rekap memakai nama lokasi. */
return new class extends Migration
{
    private const COLUMNS = ['nama_resmi', 'nama_area', 'luas_area'];

    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            foreach (self::COLUMNS as $column) {
                $table->string($column)->nullable();
            }
        });
    }

    public function down(): void
    {
        $filled = DB::table('locations')->where(fn ($query) => $query->whereNotNull(self::COLUMNS, 'or'))->count();

        if ($filled > 0) {
            throw new RuntimeException("Migrasi dihentikan, data tidak diubah. Ada {$filled} lokasi yang data rekapnya akan hilang.");
        }

        Schema::table('locations', fn (Blueprint $table) => $table->dropColumn(self::COLUMNS));
    }
};
