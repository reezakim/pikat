<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** P41: satu siswa boleh memegang beberapa unit sejenis, dan beberapa jenis tampil sebagai satu kelompok. */
return new class extends Migration
{
    public function up(): void
    {
        // Batasnya kini dihitung BorrowingWorkflow setelah baris users dikunci.
        DB::statement('DROP INDEX IF EXISTS borrowing_items_one_per_borrower_unique');

        Schema::table('catalog_items', fn (Blueprint $table) => $table->string('kelompok_siswa', 100)->nullable());

        Schema::table('borrowing_items', function (Blueprint $table) {
            $table->string('kelompok_snapshot', 100)->nullable();
            // Pengganti indeks unik untuk mencari barang yang dipegang seorang siswa.
            $table->index(['borrower_id', 'item_status']);
        });
    }

    public function down(): void
    {
        $this->stopOnViolations();

        Schema::table('borrowing_items', function (Blueprint $table) {
            $table->dropIndex(['borrower_id', 'item_status']);
            $table->dropColumn('kelompok_snapshot');
        });
        Schema::table('catalog_items', fn (Blueprint $table) => $table->dropColumn('kelompok_siswa'));

        DB::statement("CREATE UNIQUE INDEX borrowing_items_one_per_borrower_unique ON borrowing_items (borrower_id, catalog_item_id)
            WHERE borrowing_type = 'loan' AND item_status IN ('requested', 'approved', 'issued')");
    }

    /** Data yang melanggar aturan lama dilaporkan, tidak diubah dan tidak dihapus. */
    private function stopOnViolations(): void
    {
        $violations = DB::table('borrowing_items')
            ->join('borrowings', 'borrowings.id', '=', 'borrowing_items.borrowing_id')
            ->join('catalog_items', 'catalog_items.id', '=', 'borrowing_items.catalog_item_id')
            ->where('borrowing_items.borrowing_type', 'loan')
            ->whereIn('borrowing_items.item_status', ['requested', 'approved', 'issued'])
            ->groupBy('borrowing_items.borrower_id', 'catalog_items.id', 'catalog_items.name')
            ->havingRaw('count(*) > 1')
            ->selectRaw("borrowing_items.borrower_id, catalog_items.name, count(*) AS jumlah, string_agg(DISTINCT borrowings.transaction_number, ', ') AS transaksi")
            ->get();

        if ($violations->isNotEmpty()) {
            throw new RuntimeException('Migrasi dihentikan, data tidak diubah. Siswa memegang lebih dari 1 unit barang yang sama: '
                .$violations->map(fn ($row) => "pengguna #{$row->borrower_id}, {$row->name} {$row->jumlah} unit ({$row->transaksi})")->implode('; ')
                .'. Tolak atau selesaikan transaksinya lebih dulu, lalu jalankan lagi.');
        }
    }
};
