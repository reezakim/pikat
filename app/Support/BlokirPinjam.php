<?php

namespace App\Support;

use Carbon\CarbonInterface;

/** Keadaan sanksi seorang siswa, untuk pesan penolakan dan spanduk. */
readonly class BlokirPinjam
{
    public const LEWAT_TENGGAT = 'lewat-tenggat';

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
