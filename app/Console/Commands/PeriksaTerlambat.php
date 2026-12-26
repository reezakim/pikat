<?php

namespace App\Console\Commands;

use App\Enums\RoleName;
use App\Models\Borrowing;
use App\Notifications\BarangTerlambat;
use App\Notifications\WaktuKembaliLewat;
use App\Services\Pemberitahuan;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Memberi tahu Toolman dan peminjamnya tentang barang yang lewat waktu kembali. Dijalankan penjadwal tiap menit (routes/console.php).
 *
 * Satu notifikasi per orang per transaksi per waktu kembali: overdue_notified_due_at mencatat waktu kembali yang sudah
 * diberitahukan, jadi jalan berulang tidak mengirim ulang. Hanya memberi tahu, tidak mengubah status atau sanksi.
 */
class PeriksaTerlambat extends Command
{
    protected $signature = 'pikat:periksa-terlambat';

    protected $description = 'Beri tahu Toolman dan peminjam tentang barang yang lewat waktu kembali';

    public function handle(Pemberitahuan $kabar): int
    {
        $terkirim = 0;

        foreach ($this->belumDiberitahu(Borrowing::query())->orderBy('id')->pluck('id') as $id) {
            $terkirim += DB::transaction(function () use ($id, $kabar): int {
                // Diperiksa ulang setelah dikunci: barangnya bisa saja baru diterima, atau proses lain sudah mengirim.
                $pinjaman = $this->belumDiberitahu(Borrowing::query()->whereKey($id))->lockForUpdate()->first();

                if ($pinjaman === null) {
                    return 0;
                }

                $pinjaman->forceFill(['overdue_notified_due_at' => $pinjaman->approved_due_at])->save();
                $kabar->kePeran(RoleName::Toolman, new BarangTerlambat($pinjaman));
                $kabar->ke($pinjaman->user_id, new WaktuKembaliLewat($pinjaman));

                return 1;
            });
        }

        if ($terkirim > 0) {
            $this->info("Toolman dan peminjam diberi tahu tentang {$terkirim} transaksi yang lewat waktu kembali.");
        }

        return self::SUCCESS;
    }

    /**
     * @param  Builder<Borrowing>  $query
     * @return Builder<Borrowing>
     */
    private function belumDiberitahu(Builder $query): Builder
    {
        return $query->overdue()->where(fn (Builder $query) => $query
            ->whereNull('overdue_notified_due_at')
            ->orWhereColumn('overdue_notified_due_at', '<>', 'approved_due_at'));
    }
}
