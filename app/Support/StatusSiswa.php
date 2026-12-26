<?php

namespace App\Support;

use App\Enums\BorrowingItemStatus;
use App\Enums\BorrowingStatus;
use App\Models\Borrowing;
use App\Models\BorrowingComponent;
use App\Models\BorrowingItem;
use Carbon\CarbonInterface;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

/**
 * Kotak status di Pinjaman saya: satu jawaban untuk "aku harus apa".
 *
 * Bila beberapa keadaan berlaku, urutannya: terlambat, unit belum kembali, kelengkapan kurang, tindak lanjut, lalu status biasa.
 */
readonly class StatusSiswa
{
    private function __construct(
        public string $judul,
        public ?string $keterangan,
        public Heroicon $ikon,
        /** Kelas warna di pikat.css: bahaya, tunggu, jalan, beres, atau netral. */
        public string $nada,
    ) {}

    public static function untuk(Borrowing $pinjaman): self
    {
        $unit = $pinjaman->grantedItems()->toBase();
        $dipegang = $unit->where('item_status', BorrowingItemStatus::Issued);
        $sisa = "{$dipegang->count()} dari {$unit->count()} unit belum kembali";
        $sebagian = $dipegang->isNotEmpty() && $dipegang->count() < $unit->count();
        $kurang = $unit->flatMap->components->filter->isUnresolved()->values();

        return match (true) {
            $pinjaman->isPastDue() => new self(
                'Terlambat. Kembalikan sekarang',
                self::kalimat($sebagian ? "{$sisa}." : 'Waktu kembalinya '.Waktu::tampil($pinjaman->approved_due_at).'.', self::bawaJuga($dipegang)),
                Heroicon::OutlinedExclamationTriangle, 'bahaya',
            ),
            $sebagian => new self($sisa, self::kalimat(self::sebelum($pinjaman->approved_due_at).'.', self::bawaJuga($dipegang)), Heroicon::OutlinedClock, 'tunggu'),
            $kurang->isNotEmpty() => new self((new KelengkapanKurang($kurang))->keadaan(), 'Barangnya sudah diterima Toolman.', Heroicon::OutlinedXCircle, 'bahaya'),
            $unit->contains('item_status', BorrowingItemStatus::FollowUp) => new self(
                'Ada kerusakan yang sedang ditangani', 'Barangnya sudah diterima Toolman.', Heroicon::OutlinedWrench, 'bahaya',
            ),
            default => self::biasa($pinjaman, $dipegang),
        };
    }

    /** Sudah tidak ada yang perlu dilakukan, jadi kartunya cukup satu baris. */
    public static function sudahBerakhir(Borrowing $pinjaman): bool
    {
        return in_array($pinjaman->status, [BorrowingStatus::Completed, BorrowingStatus::Rejected, BorrowingStatus::Cancelled], true);
    }

    /** @param  Collection<int, BorrowingItem>  $dipegang */
    private static function biasa(Borrowing $pinjaman, Collection $dipegang): self
    {
        $minta = $pinjaman->isRequest();

        return match ($pinjaman->status) {
            BorrowingStatus::PendingApproval => new self('Tunggu persetujuan Toolman', 'Kamu belum perlu ke bengkel.', Heroicon::OutlinedHandRaised, 'tunggu'),
            BorrowingStatus::Approved => new self(
                'Ambil barangnya di Toolman',
                $minta ? 'Barang ini tidak perlu dikembalikan.' : 'Waktu kembali: '.Waktu::tampil($pinjaman->approved_due_at).'.',
                Heroicon::OutlinedShoppingBag, 'jalan',
            ),
            BorrowingStatus::Active => new self(
                self::sebelum($pinjaman->approved_due_at),
                self::kalimat(self::hari($pinjaman->approved_due_at).', ke Toolman.', self::bawaJuga($dipegang)),
                Heroicon::OutlinedClock, 'jalan',
            ),
            BorrowingStatus::ReturnReceived, BorrowingStatus::InspectionPending => new self(
                'Sudah dikembalikan', 'Toolman sedang memeriksa barangnya.', Heroicon::OutlinedInboxArrowDown, 'jalan',
            ),
            BorrowingStatus::FollowUp => new self('Ada kerusakan yang sedang ditangani', 'Barangnya sudah diterima Toolman.', Heroicon::OutlinedWrench, 'bahaya'),
            BorrowingStatus::Completed => new self(
                'Selesai', $minta ? 'Barangnya sudah kamu terima.' : 'Semua barang sudah kembali dan diperiksa.', Heroicon::OutlinedCheckCircle, 'beres',
            ),
            BorrowingStatus::Rejected => new self(
                'Ditolak', filled($pinjaman->rejection_reason) ? "Alasan: {$pinjaman->rejection_reason}" : null, Heroicon::OutlinedXCircle, 'bahaya',
            ),
            BorrowingStatus::Cancelled => new self('Dibatalkan', null, Heroicon::OutlinedNoSymbol, 'netral'),
        };
    }

    /** "Kembalikan sebelum 15.00". Harinya ikut disebut bila bukan hari ini, supaya jamnya tidak dikira hari ini. */
    private static function sebelum(CarbonInterface $waktu): string
    {
        $lokal = self::lokal($waktu);
        $hari = match (true) {
            $lokal->isSameDay(self::lokal(now())) => '',
            $lokal->lt(self::lokal(now())->startOfDay()->addDays(7)) => $lokal->translatedFormat('l').' ',
            default => $lokal->translatedFormat('j M').' ',
        };

        return "Kembalikan {$hari}sebelum {$lokal->format('H.i')}";
    }

    /** "Hari ini, 26 Des" atau "Senin, 28 Des 2026". */
    private static function hari(CarbonInterface $waktu): string
    {
        $lokal = self::lokal($waktu);

        return $lokal->isSameDay(self::lokal(now())) ? 'Hari ini, '.$lokal->translatedFormat('j M') : $lokal->translatedFormat('l, j M Y');
    }

    private static function lokal(CarbonInterface $waktu): CarbonInterface
    {
        return $waktu->avoidMutation()->setTimezone(config('pikat.display_timezone'));
    }

    /**
     * "Bawa 3 adaptornya juga.", atau null bila unit yang masih dipegang diserahkan tanpa kelengkapan.
     *
     * @param  Collection<int, BorrowingItem>  $dipegang
     */
    private static function bawaJuga(Collection $dipegang): ?string
    {
        $jumlah = $dipegang->flatMap->components->where('issued_quantity', '>', 0)
            ->groupBy(fn (BorrowingComponent $satu): string => Kunci::dari($satu->component_name_snapshot))
            ->map(fn (Collection $sama): array => [(int) $sama->sum('issued_quantity'), Kelengkapan::kecil($sama->first()->component_name_snapshot)])->values();

        if ($jumlah->isEmpty()) {
            return null;
        }

        if ($jumlah->count() > 1) {
            return 'Bawa juga '.$jumlah->map(fn (array $satu): string => "{$satu[0]} {$satu[1]}")->join(', ', ' dan ').'.';
        }

        [$berapa, $nama] = $jumlah[0];

        // "kabel USB-nya", tetapi "adaptornya".
        return 'Bawa '.($berapa > 1 ? "{$berapa} " : '').$nama.(preg_match('/[\p{Lu}\d]$/u', $nama) === 1 ? '-nya' : 'nya').' juga.';
    }

    private static function kalimat(?string ...$bagian): string
    {
        return implode(' ', array_filter($bagian));
    }
}
