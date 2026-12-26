<?php

namespace App\Support;

use App\Exceptions\WorkflowException;
use App\Models\BorrowingComponent;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Daftar kelengkapan satu jenis barang: null = belum diisi, [] = memang tanpa kelengkapan, selain itu [{nama, jumlah}]. */
final class Kelengkapan
{
    public const MAKS_JUMLAH = 999;

    /**
     * Isi kolom CSV: "1 Adaptor; 1 Kabel power", atau "-". Kosong menghasilkan null, artinya tidak diubah.
     *
     * @return list<array{nama: string, jumlah: int}>|null
     */
    public static function uraikan(string $teks): ?array
    {
        if ($teks === '') {
            return null;
        }

        return $teks === '-' ? [] : self::rapikan(array_map(function (string $bagian): array {
            if (preg_match('/\A([1-9][0-9]{0,2}) (\S.{0,99})\z/u', trim($bagian), $cocok) !== 1) {
                throw new WorkflowException('kelengkapan harus seperti "1 Adaptor; 1 Kabel USB", "-", atau kosong');
            }

            return ['nama' => $cocok[2], 'jumlah' => $cocok[1]];
        }, explode(';', $teks)));
    }

    /**
     * Nama dirapikan, jumlah menjadi bilangan. Urutan kuncinya sama dengan yang dikembalikan jsonb, jadi bisa dibandingkan dengan ===.
     *
     * @param  iterable<array<string, mixed>>  $isi
     * @return list<array{nama: string, jumlah: int}>
     */
    public static function rapikan(iterable $isi, int $minimal = 1): array
    {
        $hasil = [];

        foreach ($isi as $satu) {
            $nama = CsvBerkas::rapikan((string) ($satu['nama'] ?? ''));
            $jumlah = filter_var($satu['jumlah'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimal, 'max_range' => self::MAKS_JUMLAH]]);

            if ($nama === '' || mb_strlen($nama) > 100) {
                throw new WorkflowException('Nama kelengkapan wajib diisi, paling panjang 100 karakter.');
            }

            if ($jumlah === false) {
                throw new WorkflowException("Jumlah {$nama} harus bilangan bulat {$minimal} sampai ".self::MAKS_JUMLAH.'.');
            }

            if (isset($hasil[Kunci::dari($nama)])) {
                throw new WorkflowException("{$nama} ditulis dua kali. Gabungkan jumlahnya.");
            }

            $hasil[Kunci::dari($nama)] = ['nama' => $nama, 'jumlah' => $jumlah];
        }

        return array_values($hasil);
    }

    /** @param  list<array{nama: string, jumlah: int}>  $isi */
    public static function teks(array $isi): string
    {
        return implode(', ', array_map(fn (array $satu): string => "{$satu['jumlah']} {$satu['nama']}", $isi));
    }

    /**
     * "Adaptor dan kabel USB", atau null bila kosong.
     *
     * @param  Collection<int, BorrowingComponent>  $kelengkapan
     */
    public static function gabung(Collection $kelengkapan): ?string
    {
        return $kelengkapan->isEmpty() ? null : $kelengkapan->toBase()->pluck('component_name_snapshot')->values()
            ->map(fn (string $nama, int $urutan): string => $urutan === 0 ? $nama : self::kecil($nama))->join(', ', ' dan ');
    }

    /** Nama di tengah kalimat: "adaptor", "kabel USB". Singkatan di depan tetap: "USB hub". */
    public static function kecil(string $nama): string
    {
        return preg_match('/^\p{Lu}(?!\p{Lu})/u', $nama) === 1 ? Str::lcfirst($nama) : $nama;
    }

    /** Ikon menurut namanya. Yang tidak dikenal memakai ikon kelengkapan biasa. */
    public static function ikon(string $nama): Heroicon
    {
        $nama = mb_strtolower($nama);

        return match (true) {
            Str::contains($nama, ['adaptor', 'adapter', 'charger', 'pengisi daya']) => Heroicon::OutlinedBolt,
            Str::contains($nama, ['kabel', 'cable']) => Heroicon::OutlinedLink,
            Str::contains($nama, ['unit utama', 'remote']) => Heroicon::OutlinedSignal,
            default => Heroicon::OutlinedPuzzlePiece,
        };
    }
}
