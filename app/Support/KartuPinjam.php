<?php

namespace App\Support;

use App\Models\CatalogItem;
use App\Models\Photo;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/** Satu kartu di tab Pinjam: satu kelompok barang, atau satu jenis bila tanpa kelompok. */
final readonly class KartuPinjam
{
    /**
     * @param  Collection<int, CatalogItem>  $jenis  jenis yang tampil ke peminjamnya, dimuat dengan withCardCounts()
     * @param  ?int  $batas  unit yang boleh dipegang satu siswa, atau null untuk Guru dan Kaprog yang tidak dibatasi
     * @param  ?CatalogItem  $jenisBatasJam  jenis dengan batas jam paling awal di kelompok ini
     */
    public function __construct(
        public string $kunci,
        public string $nama,
        public ?string $kelompok,
        public Collection $jenis,
        public ?int $batas,
        private ?CatalogItem $jenisBatasJam,
    ) {}

    /** Id jenis terkecil, dipakai sebagai kunci keranjang dan tombol. */
    public function id(): int
    {
        return (int) $this->jenis->min('id');
    }

    public function tersedia(): int
    {
        return (int) $this->jenis->sum('available_count');
    }

    public function total(): int
    {
        return (int) $this->jenis->sum('total_count');
    }

    public function dipinjam(): int
    {
        return (int) $this->jenis->sum('issued_count');
    }

    /** Unit lagi yang boleh diambil orang yang sudah memegang $dipegang unit: yang tersedia, atau sisa jatahnya bila lebih kecil. */
    public function bolehDiambil(int $dipegang): int
    {
        return $this->batas === null ? $this->tersedia() : max(0, min($this->tersedia(), $this->batas - $dipegang));
    }

    public function jatahHabis(int $dipegang): bool
    {
        return $this->batas !== null && $dipegang >= $this->batas;
    }

    /** Yang ikut diserahkan, atau null bila tidak ada atau belum diisi. */
    public function kelengkapan(): ?string
    {
        $isi = $this->jenis->pluck('kelengkapan')->unique(fn (?array $satu): string => json_encode($satu));

        return match (true) {
            $isi->filter()->isEmpty() => null,
            $isi->count() > 1 => 'Kelengkapan mengikuti unit yang diberikan. Wajib kembali lengkap.',
            default => 'Termasuk: '.Kelengkapan::teks($isi->first()).'. Wajib kembali lengkap.',
        };
    }

    public function foto(): ?Photo
    {
        return $this->jenis->pluck('coverPhoto')->filter()->first();
    }

    public function labelBatasJam(): ?string
    {
        return $this->jenisBatasJam?->cutoffLabel();
    }

    public function lewatBatasJam(CarbonInterface $waktu): bool
    {
        return (bool) $this->jenisBatasJam?->isAfterCutoff($waktu);
    }

    public function peringatanBatasJam(): string
    {
        return "{$this->nama} biasanya tidak dipinjamkan setelah {$this->labelBatasJam()} WIB supaya tidak terlambat dikembalikan.";
    }

    /**
     * Membagi jumlah ke jenis yang unitnya tersedia, yang paling banyak lebih dulu.
     *
     * @return array<int, int> [catalog_item_id => jumlah]
     */
    public function bagi(int $jumlah): array
    {
        $bagian = [];

        foreach ($this->jenis->sortBy([['available_count', 'desc'], ['id', 'asc']]) as $item) {
            $ambil = min($jumlah, (int) $item->available_count);

            if ($ambil > 0) {
                $bagian[$item->id] = $ambil;
                $jumlah -= $ambil;
            }
        }

        return $bagian;
    }
}
