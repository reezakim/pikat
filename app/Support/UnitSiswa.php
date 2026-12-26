<?php

namespace App\Support;

use App\Enums\BorrowingItemStatus;
use App\Enums\ComponentStatus;
use App\Models\Borrowing;
use App\Models\BorrowingComponent;
use App\Models\BorrowingItem;
use App\Models\Photo;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

/** Daftar unit di Pinjaman saya: nama, nomor, dan satu lencana. Yang perlu perhatian paling atas. */
final class UnitSiswa
{
    /**
     * Semua unit yang diterima siswa. Unit sejenis dengan keadaan sama digabung.
     *
     * @return list<array{nama: string, nomor: string, foto: ?Photo, lencana: ?array{teks: string, warna: string, ikon: Heroicon}}>
     */
    public static function untuk(Borrowing $pinjaman): array
    {
        $unit = $pinjaman->items->toBase()->filter(fn (BorrowingItem $item): bool => $item->asset !== null);
        $nama = $pinjaman->itemNames(forStudent: true);
        $sebagian = $unit->contains('item_status', BorrowingItemStatus::Issued) && ! $unit->every('item_status', BorrowingItemStatus::Issued);

        return $unit->map(fn (BorrowingItem $item): array => [
            'nama' => $nama[$item->id],
            'nomor' => $item->asset->inventory_number,
            'foto' => $item->asset->displayPhoto(),
            'keadaan' => self::keadaan($item, $sebagian),
        ])
            ->groupBy(fn (array $satu): string => implode('|', [$satu['nama'], $satu['foto']?->id, ...array_slice($satu['keadaan'] ?? [], 0, 2)]))
            // Pengurutannya stabil, jadi unit dengan tingkat yang sama tetap urut seperti di transaksinya.
            ->sortBy(fn (Collection $sama): int => $sama->first()['keadaan'][0] ?? 3)
            ->map(fn (Collection $sama): array => [
                'nama' => ($sama->count() > 1 ? "{$sama->count()}x " : '').$sama->first()['nama'],
                'nomor' => Ringkas::nomor($sama->pluck('nomor')),
                'foto' => $sama->first()['foto'],
                'lencana' => self::lencana($sama->first()['keadaan'], $sama->count()),
            ])->values()->all();
    }

    /** @return array{0: int, 1: string, 2: string, 3: Heroicon, 4?: list<array{0: int, 1: string}>}|null [tingkat, teks, warna, ikon, isi yang dijumlahkan per unit] */
    private static function keadaan(BorrowingItem $item, bool $sebagian): ?array
    {
        $kelengkapan = $item->components->toBase();
        $diserahkan = $kelengkapan->where('issued_quantity', '>', 0);
        $status = fn (ComponentStatus $satu): Collection => $diserahkan->where('verification_status', $satu);

        return match (true) {
            $sebagian && $item->item_status === BorrowingItemStatus::Issued => [0, 'Belum kembali', 'warning', Heroicon::Clock],
            $status(ComponentStatus::PendingVerification)->isNotEmpty() => [1, implode(', ', array_filter([
                self::sebut($status(ComponentStatus::PendingVerification), 'belum'), self::sebut($status(ComponentStatus::Damaged), 'rusak'),
            ])), 'danger', Heroicon::XCircle],
            $status(ComponentStatus::Damaged)->isNotEmpty() => [1, self::sebut($status(ComponentStatus::Damaged), 'rusak'), 'danger', Heroicon::ExclamationTriangle],
            $item->item_status === BorrowingItemStatus::FollowUp => [2, $item->damagedParts() === null ? 'Rusak' : "{$item->damagedParts()} rusak", 'danger', Heroicon::ExclamationTriangle],
            // Jenis yang memang tanpa kelengkapan atau belum diisi, dan pinjaman sebelum kelengkapan dicatat.
            $kelengkapan->isEmpty() => null,
            $diserahkan->isEmpty() => [5, 'Tanpa '.$kelengkapan->map(fn (BorrowingComponent $satu): string => Kelengkapan::kecil($satu->component_name_snapshot))->implode(', '), 'gray', Heroicon::MinusCircle],
            $status(ComponentStatus::Pending)->isNotEmpty() => [3, $diserahkan->map->label()->implode(', '), 'gray',
                Kelengkapan::ikon($diserahkan->first()->component_name_snapshot),
                $diserahkan->map(fn (BorrowingComponent $satu): array => [$satu->issued_quantity, Kelengkapan::kecil($satu->component_name_snapshot)])->values()->all()],
            $status(ComponentStatus::DamagedConfirmed)->isNotEmpty() => [5, "{$item->damagedParts()} rusak", 'gray', Heroicon::ExclamationTriangle],
            $status(ComponentStatus::MissingConfirmed)->isNotEmpty() => [5, 'Ditutup Toolman', 'gray', Heroicon::NoSymbol],
            default => [4, 'Lengkap', 'success', Heroicon::CheckCircle],
        };
    }

    /**
     * @param  array{0: int, 1: string, 2: string, 3: Heroicon, 4?: list<array{0: int, 1: string}>}|null  $keadaan
     * @return array{teks: string, warna: string, ikon: Heroicon}|null
     */
    private static function lencana(?array $keadaan, int $unit): ?array
    {
        return $keadaan === null ? null : [
            'teks' => isset($keadaan[4]) ? implode(', ', array_map(fn (array $satu): string => $satu[0] * $unit." {$satu[1]}", $keadaan[4])) : $keadaan[1],
            'warna' => $keadaan[2],
            'ikon' => $keadaan[3],
        ];
    }

    /** "Adaptor belum" atau "Adaptor dan kabel USB rusak". */
    private static function sebut(Collection $kelengkapan, string $keadaan): ?string
    {
        return $kelengkapan->isEmpty() ? null : Kelengkapan::gabung($kelengkapan)." {$keadaan}";
    }
}
