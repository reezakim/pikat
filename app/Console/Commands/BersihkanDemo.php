<?php

namespace App\Console\Commands;

use App\Filament\Support\MisiDemo;
use App\Services\BersihkanDemo as Pembersih;
use App\Services\RuangDemo;
use Illuminate\Console\Command;
use Throwable;

/** Dijadwalkan setiap 15 menit di server demo (routes/console.php). Ditolak bila fitur demo mati. */
class BersihkanDemo extends Command
{
    protected $signature = 'pikat:bersihkan-demo';

    protected $description = 'Hapus ruang demo yang sudah tidak aktif. Hanya di server dengan fitur demo menyala';

    public function handle(Pembersih $pembersih): int
    {
        if (! MisiDemo::aktif()) {
            $this->error('Ditolak: fitur demo tidak menyala di server ini.');

            return self::FAILURE;
        }

        $batas = RuangDemo::batasAktif();
        $terhapus = 0;
        $gagal = 0;

        foreach ($pembersih->kandidat($batas) as $id) {
            try {
                $terhapus += (int) $pembersih->hapus($id, $batas);
            } catch (Throwable $galat) {
                // Satu ruang yang bermasalah tidak menahan ruang lain.
                report($galat);
                $gagal++;
            }
        }

        $this->info("Selesai: {$terhapus} ruang demo dihapus. Respons survei tetap disimpan.");

        if ($gagal > 0) {
            $this->error("{$gagal} ruang gagal dihapus. Rinciannya ada di log aplikasi.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
