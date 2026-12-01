<?php

namespace App\Support;

/**
 * Membaca teks kelas, misalnya "XI TKJ 1", menjadi tingkat, jurusan, dan rombel.
 * Yang tidak bisa dibaca dengan pasti menghasilkan null, tidak pernah ditebak.
 */
final readonly class Kelas
{
    public const TINGKAT = [10, 11, 12];

    private const ANGKA_ROMAWI = ['X' => 10, 'XI' => 11, 'XII' => 12];

    private const PEMISAH = '[\s\p{Z}\p{Pd}._\/]';

    private function __construct(
        public int $tingkat,
        public string $jurusan,
        public ?string $rombel,
    ) {}

    public static function baca(?string $teks): ?self
    {
        $s = self::PEMISAH;
        // Angka romawi wajib diikuti pemisah: "XIPA" bisa berarti X IPA atau XI PA.
        // Rombel huruf dibatasi A sampai H: I, V, dan X bisa berarti angka romawi.
        $pola = "/\\A{$s}*(?:KELAS{$s}+)?(?:(?<romawi>XII|XI|X){$s}+|(?<angka>1[0-2]){$s}*)(?<jurusan>[A-Z]{2,20})(?:{$s}*0*(?<nomor>[1-9][0-9]?)|{$s}+(?<huruf>[A-H]))?{$s}*\\z/u";

        if (preg_match($pola, mb_strtoupper((string) $teks), $bagian, PREG_UNMATCHED_AS_NULL) !== 1) {
            return null;
        }

        return new self(
            self::tingkat($bagian['romawi'] ?? $bagian['angka']),
            $bagian['jurusan'],
            $bagian['nomor'] ?? $bagian['huruf'] ?? null,
        );
    }

    /** X, XI, XII, 10, 11, atau 12. */
    public static function tingkat(string $kata): ?int
    {
        $kata = mb_strtoupper(trim($kata));

        return self::ANGKA_ROMAWI[$kata] ?? (in_array($kata, ['10', '11', '12'], true) ? (int) $kata : null);
    }

    public function rombelLengkap(): string
    {
        return trim("{$this->jurusan} {$this->rombel}");
    }
}
