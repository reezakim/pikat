<?php

namespace App\Services;

use App\Enums\BorrowingItemStatus;
use App\Enums\BorrowingStatus;
use App\Enums\FollowUpStatus;
use App\Models\Asset;
use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Models\DemoRoom;
use App\Models\FollowUp;
use Illuminate\Support\Collection;

/**
 * Tur satu cerita (P36): status tur satu ruang demo, di database supaya tetap nyambung setelah pindah akun.
 *
 * Bab dan langkahnya di config/pikat-demo.php ("tur"). Kemajuan yang bergantung pada transaksi tidak dipercaya dari
 * browser: fakta() membacanya dari transaksi yang id-nya tercatat di ruang, bukan dari baris pertama di antrean.
 */
class TurRuang
{
    public const BARU = 'baru';

    public const JALAN = 'jalan';

    public const KELUAR = 'keluar';

    public const SELESAI = 'selesai';

    /** Bab terakhir di config: ringkasan perjalanan, bukan bab yang dikerjakan. */
    public const PENUTUP = 'penutup';

    /** Dipasang di AppServiceProvider hanya bila fitur demo menyala, bersama RuangScope. */
    public static function pasang(): void
    {
        Borrowing::created(function (Borrowing $borrowing): void {
            if ($ruang = $borrowing->user?->demo_room_id) {
                app(self::class)->catatPengajuan($ruang, $borrowing);
            }
        });
    }

    /** @return Collection<int, array<string, mixed>> */
    public static function bab(): Collection
    {
        return collect(config('pikat-demo.tur', []))->values();
    }

    /** Pinjaman dan permintaan pertama yang diajukan selama tur menjadi tokoh cerita. Yang berikutnya tidak menggantikannya. */
    public function catatPengajuan(int $ruang, Borrowing $borrowing): void
    {
        $kolom = $borrowing->isRequest() ? 'tur_permintaan_id' : 'tur_pinjaman_id';

        DemoRoom::query()->whereKey($ruang)->where('tur_status', self::JALAN)->whereNull($kolom)->update([$kolom => $borrowing->id]);
    }

    /** Dari awal, dengan pengajuan baru. Bab terjauh tetap dicatat untuk survei. */
    public function mulai(DemoRoom $ruang): void
    {
        $this->tulis($ruang, [
            'tur_status' => self::JALAN,
            'tur_langkah' => self::langkahPertama(0),
            'tur_pinjaman_id' => null,
            'tur_permintaan_id' => null,
            'tur_mulai_at' => now(),
        ]);
        $this->capai($ruang, 0);
    }

    /** Id yang tidak dikenal diabaikan. Penutup hanya bisa dicapai dari bab terakhir atau dengan melewatinya. */
    public function langkah(DemoRoom $ruang, string $id): void
    {
        $bab = self::babDari($id);

        if ($ruang->tur_status !== self::JALAN || $bab === null) {
            return;
        }

        $this->tulis($ruang, ['tur_langkah' => $id]);
        $this->capai($ruang, $bab);
    }

    public function lewatiBab(DemoRoom $ruang): void
    {
        $bab = self::babDari((string) $ruang->tur_langkah);

        if ($ruang->tur_status !== self::JALAN || $bab === null || $bab >= self::bab()->count() - 1) {
            return;
        }

        $this->tulis($ruang, ['tur_langkah' => self::langkahPertama($bab + 1)]);
        $this->capai($ruang, $bab + 1);
    }

    /** Langkahnya disimpan, jadi tur bisa dilanjutkan dari panel Misi demo. */
    public function keluar(DemoRoom $ruang): void
    {
        $this->tulis($ruang, ['tur_status' => self::KELUAR]);
    }

    public function lanjutkan(DemoRoom $ruang): void
    {
        $ruang->tur_langkah === null ? $this->mulai($ruang) : $this->tulis($ruang, ['tur_status' => self::JALAN]);
    }

    /** Penutup ditutup pengunjung. */
    public function tutup(DemoRoom $ruang): void
    {
        if ($ruang->tur_langkah === self::langkahPertama(self::bab()->count() - 1)) {
            $this->tulis($ruang, ['tur_status' => self::SELESAI, 'tur_langkah' => null]);
        }
    }

    /** @return array{status: string, langkah: ?string, fakta: list<string>} */
    public function keadaan(DemoRoom $ruang): array
    {
        return ['status' => $ruang->tur_status, 'langkah' => $ruang->tur_langkah, 'fakta' => $this->fakta($ruang)];
    }

    /**
     * Yang sudah terjadi pada pengajuan milik tur ini.
     *
     * @return list<string>
     */
    public function fakta(DemoRoom $ruang): array
    {
        $fakta = [];

        if ($ruang->tur_permintaan_id !== null) {
            $fakta[] = 'permintaan-diajukan';
        }

        $pinjaman = $ruang->tur_pinjaman_id === null ? null : Borrowing::query()->with('items')->find($ruang->tur_pinjaman_id);

        if ($pinjaman === null) {
            return $fakta;
        }

        $fakta[] = 'diajukan';
        $status = $pinjaman->status;

        if (in_array($status, [BorrowingStatus::Rejected, BorrowingStatus::Cancelled], true)) {
            return [...$fakta, 'ditolak'];
        }

        if ($status === BorrowingStatus::PendingApproval) {
            // Unit dipakai bersama: ruang lain bisa lebih dulu mengambil unit terakhirnya.
            $habis = collect(app(LoanGroups::class)->choices($pinjaman->items, $pinjaman->user))
                ->contains(fn (array $jenis): bool => ! Asset::query()->allocatable()->openTo($pinjaman->user)->whereIn('catalog_item_id', $jenis)->exists());

            return $habis ? [...$fakta, 'kehabisan'] : $fakta;
        }

        $fakta[] = 'disetujui';

        if ($status === BorrowingStatus::Approved) {
            return $fakta;
        }

        $fakta[] = 'diserahkan';
        $unit = $pinjaman->items->map(fn (BorrowingItem $item): BorrowingItemStatus => $item->item_status);

        if ($unit->contains(BorrowingItemStatus::Issued)) {
            return $fakta;
        }

        $fakta[] = 'diterima';

        if ($unit->contains(fn (BorrowingItemStatus $satu): bool => in_array($satu, [BorrowingItemStatus::ReturnReceived, BorrowingItemStatus::InspectionPending], true))) {
            return $fakta;
        }

        $fakta[] = 'diperiksa';
        $kasus = FollowUp::query()->whereIn('borrowing_item_id', $pinjaman->items->modelKeys())->with('messages')->get();

        if ($kasus->isEmpty()) {
            return [...$fakta, 'lolos'];
        }

        if ($kasus->contains('status', FollowUpStatus::Open)) {
            return $fakta;
        }

        $fakta[] = 'diteruskan';
        $pesan = $kasus->flatMap->messages;

        if ($pesan->isNotEmpty()) {
            $fakta[] = 'pesan-dikirim';
        }

        if ($pesan->contains(fn ($satu): bool => $satu->read_at !== null)) {
            $fakta[] = 'pesan-dibaca';
        }

        return $fakta;
    }

    /**
     * Selesai berarti sampai penutup dengan pesan Kaprog sudah dibaca, jadi bukan karena babnya dilewati.
     * Sekali tercatat tidak hilang saat tur diulang.
     */
    private function capai(DemoRoom $ruang, int $bab): void
    {
        $daftar = self::bab()->pluck('id');
        $isi = [];

        if ($bab > (int) ($ruang->tur_bab === null ? -1 : $daftar->search($ruang->tur_bab))) {
            $isi['tur_bab'] = $daftar[$bab];
        }

        if ($daftar[$bab] === self::PENUTUP && $ruang->tur_selesai_at === null && in_array('pesan-dibaca', $this->fakta($ruang), true)) {
            $isi['tur_selesai_at'] = now();
        }

        $this->tulis($ruang, $isi);
    }

    /** @param  array<string, mixed>  $isi */
    private function tulis(DemoRoom $ruang, array $isi): void
    {
        if ($isi !== []) {
            $ruang->forceFill($isi)->save();
        }
    }

    private static function langkahPertama(int $bab): string
    {
        return self::bab()[$bab]['langkah'][0]['id'];
    }

    private static function babDari(string $langkah): ?int
    {
        $bab = self::bab()->search(fn (array $satu): bool => in_array($langkah, array_column($satu['langkah'], 'id'), true));

        return $bab === false ? null : $bab;
    }
}
