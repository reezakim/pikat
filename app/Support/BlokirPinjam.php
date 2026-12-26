<?php

namespace App\Support;

use Carbon\CarbonInterface;

/** Keadaan yang menahan seorang siswa meminjam, untuk pesan penolakan dan spanduk. */
readonly class BlokirPinjam
{
    public const LEWAT_TENGGAT = 'lewat-tenggat';

    /** Kelengkapan yang belum selesai. Bukan sanksi: lepas sendiri begitu semuanya diselesaikan. */
    public const KELENGKAPAN = 'kelengkapan';

    public const BERJALAN = 'berjalan';

    public const MENUNGGU = 'menunggu';

    public function __construct(
        public string $jenis,
        public string $pesan,
        public ?CarbonInterface $sampai = null,
    ) {}

    /** Sisa detik menurut server. Hitung mundur di layar mulai dari angka ini. */
    public function sisaDetik(): int
    {
        return $this->sampai === null ? 0 : max(0, $this->sampai->getTimestamp() - now()->getTimestamp());
    }
}
