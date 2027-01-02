<?php

namespace App\Filament\Admin\Pages;

use App\Enums\BorrowingItemStatus;
use App\Enums\BorrowingStatus;
use App\Enums\BorrowingType;
use App\Enums\ConditionStatus;
use App\Enums\ExtensionStatus;
use App\Enums\FollowUpStatus;
use App\Filament\Admin\Actions\AssetActions;
use App\Filament\Admin\Actions\BorrowingActions;
use App\Filament\Admin\Resources\AssetResource;
use App\Filament\Admin\Widgets\AntreanDipinjam;
use App\Filament\Admin\Widgets\AntreanPemeriksaan;
use App\Filament\Admin\Widgets\AntreanPersetujuan;
use App\Filament\Admin\Widgets\AntreanRusak;
use App\Filament\Admin\Widgets\AntreanSanksi;
use App\Filament\Admin\Widgets\AntreanSiapDiambil;
use App\Filament\Admin\Widgets\AntreanStokMenipis;
use App\Filament\Admin\Widgets\AntreanTambahWaktu;
use App\Filament\Admin\Widgets\AntreanVerifikasi;
use App\Filament\Support\FotoBarang;
use App\Filament\Support\TurDemo;
use App\Models\Asset;
use App\Models\Borrowing;
use App\Models\BorrowingComponent;
use App\Models\BorrowingItem;
use App\Models\DueExtension;
use App\Models\FollowUp;
use App\Support\PohonLokasi;
use App\Support\Ringkas;
use App\Support\Waktu;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\On;
use UnitEnum;

class MejaToolman extends Page
{
    private const JENIS_SAH = ['semua', 'pinjam', 'minta'];

    private const POLA_KODE = '/^[A-Z0-9][A-Z0-9._\/-]{1,63}$/';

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

    /**
     * Dipanggil saat QR dipindai di Meja Toolman (kamera HP atau USB scanner).
     * Menyaring antrean sekaligus membuka Card Aset Cepat tanpa mutasi database otomatis.
     *
     * @return array{ditemukan: bool, jenis: string, nada: string, pesan: string}
     */
    public function bukaKartuScan(string $kode): array
    {
        abort_unless(static::canAccess(), 403);

        $nomor = strtoupper(trim($kode));

        if ($nomor === '' || preg_match(self::POLA_KODE, $nomor) !== 1) {
            return [
                'ditemukan' => false,
                'jenis' => 'tidak-valid',
                'nada' => 'err',
                'pesan' => 'Kode QR tidak valid. Pastikan memindai stiker label inventaris PIKAT.',
            ];
        }

        $this->cari = $nomor;

        $aset = Asset::query()
            ->where('is_active', true)
            ->whereRaw('UPPER(inventory_number) = ?', [$nomor])
            ->first();

        if ($aset === null) {
            $pinjaman = Borrowing::query()
                ->whereRaw('UPPER(transaction_number) = ?', [$nomor])
                ->first();

            if ($pinjaman !== null) {
                return $this->bukaAksiTransaksiScan($pinjaman);
            }

            return [
                'ditemukan' => false,
                'jenis' => 'kosong',
                'nada' => 'warn',
                'pesan' => "Kode {$nomor} tidak ditemukan di daftar aset aktif.",
            ];
        }

        if ($this->mountedActions !== [] && $this->getMountedAction()?->getName() === 'kartuAsetCepat') {
            $this->replaceMountedAction('kartuAsetCepat', ['asset_id' => $aset->id]);
        } else {
            $this->mountAction('kartuAsetCepat', ['asset_id' => $aset->id]);
        }

        return [
            'ditemukan' => true,
            'jenis' => 'aset',
            'nada' => 'ok',
            'pesan' => "Terbaca: {$aset->inventory_number}",
        ];
    }

    public function kartuAsetCepatAction(): Action
    {
        return Action::make('kartuAsetCepat')
            ->visible(fn (): bool => static::canAccess())
            ->modalHeading('Kartu aset cepat')
            ->modalWidth(Width::Large)
            ->modalContent(function (array $arguments) {
                $konteks = $this->konteksKartuAset($arguments);

                return view('filament.admin.kartu-aset-cepat', [
                    'konteks' => $konteks,
                ]);
            })
            ->modalSubmitAction(function (Action $action, array $arguments): Action|false {
                $cta = $this->konteksKartuAset($arguments)['cta'] ?? null;

                if ($cta === null) {
                    return false;
                }

                return $action
                    ->label($cta['label'])
                    ->icon($cta['ikon'])
                    ->color('primary');
            })
            ->extraModalFooterActions(function (array $arguments): array {
                $konteks = $this->konteksKartuAset($arguments);

                if ($konteks === null || $konteks['cta'] !== null) {
                    return [];
                }

                /** @var Asset $aset */
                $aset = $konteks['aset'];

                return array_values(array_filter([
                    Action::make('lihatDetailAset')
                        ->label('Lihat detail aset')
                        ->icon(Heroicon::OutlinedEye)
                        ->color('gray')
                        ->outlined()
                        ->url(AssetResource::getUrl('index', ['tableSearch' => $aset->inventory_number], panel: 'admin')),
                    Gate::allows('manageLabels', Asset::class)
                        ? Action::make('cetakUlangLabel')
                            ->label('Cetak ulang label')
                            ->icon(Heroicon::OutlinedQrCode)
                            ->color('gray')
                            ->outlined()
                            ->url(route('admin.aset.cetak-label', ['ids' => $aset->id]), shouldOpenInNewTab: true)
                        : null,
                ]));
            })
            ->modalCancelActionLabel('Tutup')
            ->action(function (array $arguments): void {
                $cta = $this->konteksKartuAset($arguments)['cta'] ?? null;

                if ($cta === null) {
                    return;
                }

                $this->replaceMountedAction($cta['aksi'], $cta['argumen']);
            });
    }

    public function tinjauAction(): Action
    {
        return BorrowingActions::review()
            ->record(fn (array $arguments): ?Borrowing => $this->cariPinjaman($arguments));
    }

    public function serahkanAction(): Action
    {
        return BorrowingActions::checkout()
            ->record(fn (array $arguments): ?Borrowing => $this->cariPinjaman($arguments));
    }

    public function terimaAction(): Action
    {
        return BorrowingActions::receive()
            ->record(fn (array $arguments): ?Borrowing => $this->cariPinjaman($arguments));
    }

    public function periksaAction(): Action
    {
        return BorrowingActions::inspect()
            ->record(fn (array $arguments): ?Borrowing => $this->cariPinjaman($arguments));
    }

    public function kelengkapanAction(): Action
    {
        return BorrowingActions::components()
            ->record(fn (array $arguments): ?Borrowing => $this->cariPinjaman($arguments));
    }

    public function verifikasiAction(): Action
    {
        return AssetActions::verifikasi()
            ->record(fn (array $arguments): ?Asset => $this->cariAset($arguments));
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

    /**
     * Menyusun konteks lengkap Card Aset Cepat berdasarkan status aktual aset dan transaksi aktifnya.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>|null
     */
    private function konteksKartuAset(array $arguments): ?array
    {
        $aset = $this->cariAset($arguments);

        if ($aset === null) {
            return null;
        }

        /** @var ?BorrowingItem $itemAktif */
        $itemAktif = $aset->borrowingItems()
            ->whereIn('item_status', BorrowingItemStatus::activeAllocations())
            ->with(['borrowing.user.role', 'components', 'returnInspection'])
            ->latest('id')
            ->first();

        $pinjaman = $itemAktif?->borrowing;
        $masalahKelengkapan = $itemAktif !== null
            ? $itemAktif->components->filter->isUnresolved()->map(fn (BorrowingComponent $part): string => $part->problem())->values()->all()
            : [];

        $statusLabel = 'Tersedia di rak';
        $statusNada = 'ok';
        $cta = null;

        if ($itemAktif !== null && $pinjaman !== null && $itemAktif->item_status === BorrowingItemStatus::Approved && $pinjaman->status === BorrowingStatus::Approved) {
            $statusLabel = 'Siap diambil';
            $statusNada = 'ok';
            $cta = [
                'label' => 'Serahkan barang',
                'aksi' => 'serahkan',
                'argumen' => ['borrowing_id' => $pinjaman->id],
                'ikon' => Heroicon::ArrowUpRight,
            ];
        } elseif ($itemAktif !== null && $pinjaman !== null && $itemAktif->item_status === BorrowingItemStatus::Issued && $pinjaman->status === BorrowingStatus::Active) {
            $statusLabel = 'Sedang dipinjam';
            $statusNada = $pinjaman->isPastDue() ? 'err' : 'info';
            $cta = [
                'label' => 'Terima kembali',
                'aksi' => 'terima',
                'argumen' => ['borrowing_id' => $pinjaman->id],
                'ikon' => Heroicon::InboxArrowDown,
            ];
        } elseif ($itemAktif !== null && $pinjaman !== null && in_array($itemAktif->item_status, BorrowingItemStatus::awaitingInspection(), true)) {
            $statusLabel = 'Menunggu pemeriksaan';
            $statusNada = 'warn';
            $cta = $masalahKelengkapan !== []
                ? [
                    'label' => 'Selesaikan kelengkapan',
                    'aksi' => 'kelengkapan',
                    'argumen' => ['borrowing_id' => $pinjaman->id],
                    'ikon' => Heroicon::PuzzlePiece,
                ]
                : [
                    'label' => 'Periksa barang',
                    'aksi' => 'periksa',
                    'argumen' => ['borrowing_id' => $pinjaman->id, 'item_id' => $itemAktif->id],
                    'ikon' => Heroicon::MagnifyingGlass,
                ];
        } elseif ($aset->needs_verification) {
            $statusLabel = 'Perlu verifikasi';
            $statusNada = 'warn';
            $cta = [
                'label' => 'Verifikasi aset',
                'aksi' => 'verifikasi',
                'argumen' => ['asset_id' => $aset->id],
                'ikon' => Heroicon::OutlinedClipboardDocumentCheck,
            ];
        } elseif ($aset->allocationBlockReason() !== null) {
            $statusLabel = $aset->allocationBlockLabel() ?? $aset->operational_status->getLabel();
            $statusNada = $aset->condition_status === ConditionStatus::Damaged ? 'err' : 'netral';
        }

        $statusLabelQr = match (true) {
            $aset->isLabeled() && $aset->isLabelQueued() => 'Sudah berlabel (antre cetak ulang)',
            $aset->isLabeled() => 'Sudah berlabel',
            $aset->isLabelQueued() => 'Antre cetak label',
            default => 'Belum berlabel',
        };

        $pohon = new PohonLokasi;

        return [
            'aset' => $aset,
            'foto' => FotoBarang::url($aset->displayPhoto(), $aset->catalogItem),
            'nama' => Ringkas::lengkap($aset->catalogItem),
            'lokasi' => $pohon->nama($aset->location_id),
            'kondisi' => $aset->condition_status->getLabel(),
            'status_label_qr' => $statusLabelQr,
            'status_label' => $statusLabel,
            'status_nada' => $statusNada,
            'transaksi' => $pinjaman === null ? null : [
                'kode' => $pinjaman->transaction_number,
                'peminjam' => $pinjaman->user->name,
                'kelas' => $pinjaman->user->keteranganPeminjam(),
                'waktu_kembali' => $pinjaman->dueAt() ? Waktu::tampil($pinjaman->dueAt()) : '-',
                'terlambat' => $pinjaman->isPastDue(),
                'diterima' => $itemAktif?->returnInspection?->received_at ? Waktu::tampil($itemAktif->returnInspection->received_at) : null,
                'url_detail' => route('admin.peminjaman.struk', $pinjaman),
            ],
            'masalah_kelengkapan' => $masalahKelengkapan,
            'cta' => $cta,
        ];
    }

    /** @param  array<string, mixed>  $arguments */
    private function cariAset(array $arguments): ?Asset
    {
        $id = isset($arguments['asset_id']) ? (int) $arguments['asset_id'] : 0;

        if ($id <= 0) {
            return null;
        }

        return Asset::query()
            ->where('is_active', true)
            ->with(['photo', 'catalogItem.coverPhoto', 'catalogItem.type', 'catalogItem.manufacturer', 'location', 'activeAllocations'])
            ->find($id);
    }

    /** @param  array<string, mixed>  $arguments */
    private function cariPinjaman(array $arguments): ?Borrowing
    {
        $id = isset($arguments['borrowing_id']) ? (int) $arguments['borrowing_id'] : 0;

        if ($id <= 0) {
            return null;
        }

        return Borrowing::query()
            ->with(['user.role', 'approver', 'items.catalogItem.coverPhoto', 'items.catalogItem.type', 'items.catalogItem.manufacturer', 'items.asset', 'items.returnInspection', 'items.components', 'items.followUp.resolver', 'items.followUp.asset'])
            ->find($id);
    }

    /**
     * Membuka modal aksi yang tepat saat Toolman memindai QR kode transaksi (PJM-... / PMT-...) dari struk siswa.
     *
     * @return array{ditemukan: bool, jenis: string, nada: string, pesan: string}
     */
    private function bukaAksiTransaksiScan(Borrowing $pinjaman): array
    {
        return match ($pinjaman->status) {
            BorrowingStatus::PendingApproval => $this->mountAksiTransaksi($pinjaman, 'tinjau', 'Menunggu persetujuan'),
            BorrowingStatus::Approved => $this->mountAksiTransaksi($pinjaman, 'serahkan', 'Siap diambil'),
            BorrowingStatus::Active => $this->mountAksiTransaksi($pinjaman, 'terima', 'Sedang dipinjam'),
            default => [
                'ditemukan' => false,
                'jenis' => 'transaksi',
                'nada' => 'info',
                'pesan' => "Transaksi {$pinjaman->transaction_number} berstatus {$pinjaman->status->getLabel()}. Daftar antrean sudah disaring.",
            ],
        };
    }

    /** @return array{ditemukan: bool, jenis: string, nada: string, pesan: string} */
    private function mountAksiTransaksi(Borrowing $pinjaman, string $namaAksi, string $labelStatus): array
    {
        $this->mountAction($namaAksi, ['borrowing_id' => $pinjaman->id]);

        return [
            'ditemukan' => true,
            'jenis' => 'transaksi',
            'nada' => 'ok',
            'pesan' => "Terbaca transaksi {$pinjaman->transaction_number} ({$labelStatus}).",
        ];
    }
}
