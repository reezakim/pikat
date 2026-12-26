<?php

namespace App\Support;

use App\Enums\ComponentStatus;
use App\Models\BorrowingComponent;
use Illuminate\Support\Collection;

/**
 * Kelengkapan yang harus dibereskan siswa, dalam bentuk daftar untuk layar dan kalimat untuk pesan.
 *
 * Yang rusak biasanya sudah di tangan Toolman, jadi tidak pernah dihitung sebagai barang yang harus dibawa.
 */
final class KelengkapanKurang
{
    /** @param  Collection<int, BorrowingComponent>  $kelengkapan  belum selesai, dengan borrowingItem.asset, .catalogItem, dan .borrowing */
    public function __construct(private Collection $kelengkapan) {}

    /** "Bawa 2 barang ini ke Toolman", atau "Temui Toolman, 1 kelengkapan rusak". */
    public function judul(): string
    {
        $belum = $this->jumlah(rusak: false);

        return $belum > 0 ? "Bawa {$belum} barang ini ke Toolman" : "Temui Toolman, {$this->jumlah(rusak: true)} kelengkapan rusak";
    }

    /** "2 kelengkapan belum kembali", "1 kelengkapan rusak", atau keduanya. */
    public function keadaan(): string
    {
        $belum = $this->jumlah(rusak: false);
        $rusak = $this->jumlah(rusak: true);

        return match (true) {
            $belum === 0 => "{$rusak} kelengkapan rusak",
            $rusak === 0 => "{$belum} kelengkapan belum kembali",
            default => "{$belum} kelengkapan belum kembali, {$rusak} rusak",
        };
    }

    /** "Bawa ke Toolman: Adaptor PIKAT-PERA-095, 097 (PJM-20261226-0010)." */
    public function perintah(): string
    {
        return implode(' ', array_filter([
            $this->sebutkan('Bawa ke Toolman', rusak: false),
            $this->sebutkan('Temui Toolman soal yang rusak', rusak: true),
        ]));
    }

    /**
     * Yang belum kembali lebih dulu.
     *
     * @return list<array{id: int, jumlah: int, nama: string, barang: string, nomor: string, rusak: bool}>
     */
    public function daftar(): array
    {
        return $this->kelengkapan->sortBy(self::rusak(...))->map(fn (BorrowingComponent $satu): array => [
            'id' => $satu->id,
            'jumlah' => $satu->missingQuantity(),
            'nama' => $satu->component_name_snapshot,
            'barang' => $satu->borrowingItem->studentName(),
            'nomor' => $satu->borrowingItem->asset->inventory_number,
            'rusak' => self::rusak($satu),
        ])->values()->all();
    }

    private function sebutkan(string $awal, bool $rusak): ?string
    {
        $transaksi = $this->yang($rusak)->groupBy(fn (BorrowingComponent $satu): string => $satu->borrowingItem->borrowing->transaction_number)
            ->map(fn (Collection $isi, string $nomor): string => $isi
                ->groupBy(fn (BorrowingComponent $satu): string => ($satu->missingQuantity() > 1 ? "{$satu->missingQuantity()} " : '').$satu->component_name_snapshot)
                ->map(fn (Collection $sama, string $nama): string => "{$nama} ".Ringkas::nomor($sama->map(fn (BorrowingComponent $satu): string => $satu->borrowingItem->asset->inventory_number)))
                ->implode(', ')." ({$nomor})");

        return $transaksi->isEmpty() ? null : "{$awal}: {$transaksi->implode('; ')}.";
    }

    private function jumlah(bool $rusak): int
    {
        return (int) $this->yang($rusak)->sum(fn (BorrowingComponent $satu): int => $satu->missingQuantity());
    }

    /** @return Collection<int, BorrowingComponent> */
    private function yang(bool $rusak): Collection
    {
        return $this->kelengkapan->toBase()->filter(fn (BorrowingComponent $satu): bool => self::rusak($satu) === $rusak);
    }

    private static function rusak(BorrowingComponent $satu): bool
    {
        return $satu->verification_status === ComponentStatus::Damaged;
    }
}
