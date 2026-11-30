<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Satu unit per barang per siswa dan batas jam pinjam. */
return new class extends Migration
{
    public function up(): void
    {
        $this->stopOnViolations();

        Schema::table('catalog_items', function (Blueprint $table) {
            // Jam lokal WIB. Kosong = tanpa batas.
            $table->time('borrow_cutoff_time')->nullable();
        });

        Schema::table('borrowing_items', function (Blueprint $table) {
            // Salinan borrowings.user_id, karena keunikan hanya bisa dijamin dalam satu tabel.
            $table->unsignedBigInteger('borrower_id')->nullable();
            $table->string('borrowing_type')->default('loan');
            $table->boolean('after_cutoff')->default(false);
        });

        DB::statement('UPDATE borrowing_items SET borrower_id = borrowings.user_id FROM borrowings WHERE borrowings.id = borrowing_items.borrowing_id');
        DB::statement('ALTER TABLE borrowing_items ALTER COLUMN borrower_id SET NOT NULL');

        // Salinannya tidak boleh berbeda dari peminjam transaksinya.
        DB::statement('ALTER TABLE borrowings ADD CONSTRAINT borrowings_id_user_unique UNIQUE (id, user_id)');
        DB::statement('ALTER TABLE borrowing_items ADD CONSTRAINT borrowing_items_borrower_foreign
            FOREIGN KEY (borrowing_id, borrower_id) REFERENCES borrowings (id, user_id) ON DELETE RESTRICT');

        DB::statement("CREATE UNIQUE INDEX borrowing_items_one_per_borrower_unique ON borrowing_items (borrower_id, catalog_item_id)
            WHERE borrowing_type = 'loan' AND item_status IN ('requested', 'approved', 'issued')");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS borrowing_items_one_per_borrower_unique');
        DB::statement('ALTER TABLE borrowing_items DROP CONSTRAINT IF EXISTS borrowing_items_borrower_foreign');
        DB::statement('ALTER TABLE borrowings DROP CONSTRAINT IF EXISTS borrowings_id_user_unique');

        Schema::table('borrowing_items', fn (Blueprint $table) => $table->dropColumn(['borrower_id', 'borrowing_type', 'after_cutoff']));
        Schema::table('catalog_items', fn (Blueprint $table) => $table->dropColumn('borrow_cutoff_time'));
    }

    /** Data lama yang melanggar dilaporkan, tidak diubah dan tidak dihapus. */
    private function stopOnViolations(): void
    {
        $violations = DB::table('borrowing_items')
            ->join('borrowings', 'borrowings.id', '=', 'borrowing_items.borrowing_id')
            ->join('catalog_items', 'catalog_items.id', '=', 'borrowing_items.catalog_item_id')
            ->whereIn('borrowing_items.item_status', ['requested', 'approved', 'issued'])
            ->groupBy('borrowings.user_id', 'catalog_items.id', 'catalog_items.name')
            ->havingRaw('count(*) > 1')
            ->selectRaw("borrowings.user_id, catalog_items.name, count(*) AS jumlah, string_agg(DISTINCT borrowings.transaction_number, ', ') AS transaksi")
            ->get();

        if ($violations->isNotEmpty()) {
            throw new RuntimeException('Migrasi dihentikan, data tidak diubah. Siswa memegang lebih dari 1 unit barang yang sama: '
                .$violations->map(fn ($row) => "pengguna #{$row->user_id}, {$row->name} {$row->jumlah} unit ({$row->transaksi})")->implode('; ')
                .'. Tolak atau selesaikan transaksinya lebih dulu, lalu jalankan migrasi lagi.');
        }
    }
};
