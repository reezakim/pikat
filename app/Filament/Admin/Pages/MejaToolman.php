<?php

namespace App\Filament\Admin\Pages;

use App\Enums\BorrowingItemStatus;
use App\Enums\BorrowingStatus;
use App\Enums\BorrowingType;
use App\Enums\ExtensionStatus;
use App\Enums\FollowUpStatus;
use App\Filament\Admin\Actions\BorrowingActions;
use App\Filament\Admin\Widgets\AntreanDipinjam;
use App\Filament\Admin\Widgets\AntreanPemeriksaan;
use App\Filament\Admin\Widgets\AntreanPersetujuan;
use App\Filament\Admin\Widgets\AntreanRusak;
use App\Filament\Admin\Widgets\AntreanSanksi;
use App\Filament\Admin\Widgets\AntreanSiapDiambil;
use App\Filament\Admin\Widgets\AntreanStokMenipis;
use App\Filament\Admin\Widgets\AntreanTambahWaktu;
use App\Filament\Admin\Widgets\AntreanVerifikasi;
use App\Filament\Support\TurDemo;
use App\Models\Borrowing;
use App\Models\DueExtension;
use App\Models\FollowUp;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;
use UnitEnum;

class MejaToolman extends Page
{
    private const JENIS_SAH = ['semua', 'pinjam', 'minta'];

    protected static ?string $title = 'Meja Toolman';

    protected static ?string $navigationLabel = 'Meja Kerja';

    protected static ?string $slug = 'meja';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static string|UnitEnum|null $navigationGroup = 'Operasional';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.admin.meja-toolman';

    public ?string $cari = '';

    public string $jenis = 'semua';

    /** Penanda tur demo (App\Filament\Support\TurDemo). Kosong di luar demo. */
    public static function getNavigationItems(): array
    {
        return TurDemo::tandaiNavigasi(parent::getNavigationItems(), 'nav-meja');
    }

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isOperator();
    }

    public function pilihJenis(string $jenis): void
    {
        $this->jenis = in_array($jenis, self::JENIS_SAH, true) ? $jenis : 'semua';
    }

    #[On(BorrowingActions::REFRESH_EVENT)]
    public function muatUlangRingkasan(): void
    {
        // Re-render memperbarui hitungan ringkas di toolbar setelah aksi antrean selesai.
    }

    /** Jumlah antrean aktif yang menunggu tindakan Toolman (1 kueri agregat, patuh RuangScope). */
    public static function getNavigationBadge(): ?string
    {
        if (! static::canAccess()) {
            return null;
        }

        $menungguInspeksi = array_map(
            static fn (BorrowingItemStatus $status): string => $status->value,
            BorrowingItemStatus::awaitingInspection(),
        );

        $pinjam = Borrowing::query()
            ->where(fn (Builder $query) => $query
                ->whereIn('status', [BorrowingStatus::PendingApproval, BorrowingStatus::Approved])
                ->orWhereHas('items', fn (Builder $items) => $items->whereIn('item_status', $menungguInspeksi)))
            ->selectRaw('count(*)');

        $tambah = DueExtension::query()
            ->where('status', ExtensionStatus::Pending)
            ->selectRaw('count(*)');

        $rusak = FollowUp::query()
            ->where('status', FollowUpStatus::Open)
            ->selectRaw('count(*)');

        $baris = DB::query()
            ->selectSub($pinjam, 'pinjam')
            ->selectSub($tambah, 'tambah')
            ->selectSub($rusak, 'rusak')
            ->first();

        $total = (int) ($baris->pinjam ?? 0) + (int) ($baris->tambah ?? 0) + (int) ($baris->rusak ?? 0);

        return $total > 0 ? (string) $total : null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'primary';
    }

    /**
     * Hitungan datar di sisi kanan toolbar (1 kueri agregat, patuh RuangScope, cari, dan filter jenis).
     *
     * @return array{menunggu: int, siap: int, dipinjam: int, terlambat: int, periksa: int}
     */
    protected function ringkasan(): array
    {
        $tipe = match ($this->jenis) {
            'pinjam' => BorrowingType::Loan,
            'minta' => BorrowingType::Request,
            default => null,
        };

        $issued = BorrowingItemStatus::Issued->value;
        $menungguInspeksi = implode("','", array_map(
            static fn (BorrowingItemStatus $status): string => $status->value,
            BorrowingItemStatus::awaitingInspection(),
        ));

        $baris = Borrowing::query()
            ->when($tipe !== null, fn (Builder $query) => $query->where('type', $tipe))
            ->search($this->cari)
            ->toBase()
            ->selectRaw('count(*) FILTER (WHERE status = ?) AS menunggu', [BorrowingStatus::PendingApproval->value])
            ->selectRaw('count(*) FILTER (WHERE status = ?) AS siap', [BorrowingStatus::Approved->value])
            ->selectRaw('count(*) FILTER (WHERE status = ?) AS dipinjam', [BorrowingStatus::Active->value])
            ->selectRaw(
                "count(*) FILTER (WHERE status = ? AND approved_due_at < ? AND EXISTS (SELECT 1 FROM borrowing_items bi WHERE bi.borrowing_id = borrowings.id AND bi.item_status = '{$issued}')) AS terlambat",
                [BorrowingStatus::Active->value, now()->format('Y-m-d H:i:s')],
            )
            ->selectRaw(
                "count(*) FILTER (WHERE EXISTS (SELECT 1 FROM borrowing_items bi WHERE bi.borrowing_id = borrowings.id AND bi.item_status IN ('{$menungguInspeksi}'))) AS periksa",
            )
            ->first();

        return [
            'menunggu' => (int) ($baris->menunggu ?? 0),
            'siap' => (int) ($baris->siap ?? 0),
            'dipinjam' => (int) ($baris->dipinjam ?? 0),
            'terlambat' => (int) ($baris->terlambat ?? 0),
            'periksa' => (int) ($baris->periksa ?? 0),
        ];
    }

    /** @return array<int, class-string> */
    protected function antrean(): array
    {
        return [AntreanPersetujuan::class, AntreanTambahWaktu::class, AntreanSiapDiambil::class, AntreanDipinjam::class, AntreanPemeriksaan::class, AntreanRusak::class, AntreanSanksi::class];
    }

    /**
     * Pekerjaan sela: tidak ada orang yang berdiri menunggu.
     *
     * @return array<int, class-string>
     */
    protected function sela(): array
    {
        return [AntreanStokMenipis::class, AntreanVerifikasi::class];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return [
            'antrean' => $this->antrean(),
            'sela' => $this->sela(),
            'ringkasan' => $this->ringkasan(),
        ];
    }
}
