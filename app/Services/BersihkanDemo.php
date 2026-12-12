<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Models\Borrowing;
use App\Models\DemoRoom;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Menghapus ruang demo (P35) beserta akun, transaksi, pesan, tindak lanjut, dan notifikasinya. Dipanggil dari konsol.
 *
 * Respons survei dan catatan audit tetap disimpan tanpa rujukan akun. Data master yang diubah dari dalam ruang
 * (foto, tambahan stok) dipakai bersama, jadi tetap ada; hanya rujukan ke akunnya yang dialihkan ke Admin.
 */
class BersihkanDemo
{
    public function __construct(private HapusTransaksiDemo $transaksi, private AccountEraser $eraser) {}

    /**
     * @param  CarbonInterface|null  $batas  ruang yang terakhir aktif sebelum waktu ini. Null = semua ruang.
     * @return Collection<int, int>
     */
    public function kandidat(?CarbonInterface $batas): Collection
    {
        return DemoRoom::query()->when($batas, fn ($query) => $query->where('last_active_at', '<', $batas))->orderBy('id')->pluck('id');
    }

    /** Satu ruang satu transaksi. False bila ruangnya dipakai lagi sejak dicari. */
    public function hapus(int $id, ?CarbonInterface $batas): bool
    {
        return DB::transaction(function () use ($id, $batas): bool {
            $ruang = DemoRoom::query()->whereKey($id)
                ->when($batas, fn ($query) => $query->where('last_active_at', '<', $batas))->lockForUpdate()->first();

            if ($ruang === null) {
                return false;
            }

            $akun = User::query()->where('demo_room_id', $ruang->id)->orderBy('id')->lockForUpdate()->pluck('id');
            $this->transaksi->hapus(Borrowing::query()->whereIn('user_id', $akun)->orderBy('id')->lockForUpdate()->pluck('id'));

            DB::table('survey_responses')->whereIn('user_id', $akun)->update(['user_id' => null]);
            DB::table('audit_logs')->whereIn('user_id', $akun)->update(['user_id' => null]);

            // Pengunggah foto dan pencatat stok wajib terisi.
            foreach (['photos' => 'uploaded_by', 'stock_movements' => 'created_by'] as $tabel => $kolom) {
                if (DB::table($tabel)->whereIn($kolom, $akun)->exists()) {
                    DB::table($tabel)->whereIn($kolom, $akun)->update([$kolom => $this->admin()]);
                }
            }

            $berkas = $this->eraser->erase($akun->all());
            $ruang->delete();

            DB::afterCommit(function () use ($berkas): void {
                foreach ($berkas as $satu) {
                    Storage::disk($satu->disk)->delete($satu->path);
                }
            });

            return true;
        });
    }

    private function admin(): int
    {
        return User::query()->whereNull('demo_room_id')->whereRelation('role', 'name', RoleName::Admin->value)
            ->orderBy('id')->firstOrFail()->id;
    }
}
