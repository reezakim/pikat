<?php

namespace App\Models;

use App\Enums\BorrowingItemStatus;
use App\Enums\BorrowingStatus;
use App\Enums\BorrowingType;
use App\Enums\InspectionResult;
use App\Enums\InspectionType;
use App\Support\KataCari;
use App\Support\Ringkas;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Borrowing extends Model
{
    protected $fillable = [
        'transaction_number', 'type', 'user_id', 'purpose', 'requested_at', 'requested_due_at', 'approved_due_at',
        'status', 'approved_by', 'approved_at', 'rejection_reason',
    ];

    protected $attributes = ['type' => BorrowingItem::TYPE_LOAN];

    protected function casts(): array
    {
        return [
            'type' => BorrowingType::class,
            'status' => BorrowingStatus::class,
            'requested_at' => 'datetime',
            'requested_due_at' => 'datetime',
            'approved_due_at' => 'datetime',
            'approved_at' => 'datetime',
            // Tidak fillable: hanya pikat:periksa-terlambat yang mengisinya.
            'overdue_notified_due_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(BorrowingItem::class)->orderBy('id');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class);
    }

    /** Riwayat permintaan tambah tenggat, terlama lebih dulu. */
    public function extensions(): HasMany
    {
        return $this->hasMany(DueExtension::class)->orderBy('id');
    }

    public function isRequest(): bool
    {
        return $this->type === BorrowingType::Request;
    }

    /** Tenggat yang berlaku: yang disetujui, atau yang diminta selama belum ada keputusan. Minta tidak punya tenggat. */
    public function dueAt(): ?CarbonInterface
    {
        return $this->approved_due_at ?? $this->requested_due_at;
    }

    /** Lewat tenggat hanya bila masih ada unit yang belum diterima secara fisik. */
    public function isPastDue(): bool
    {
        return (bool) $this->approved_due_at?->isPast()
            && $this->items->contains(fn (BorrowingItem $item) => $item->item_status === BorrowingItemStatus::Issued);
    }

    /** Lencana batas jam dari semua barang, misal "Setelah 13.00". */
    public function cutoffLabel(): ?string
    {
        return $this->items->map(fn (BorrowingItem $item) => $item->cutoffLabel())->filter()->unique()->implode(', ') ?: null;
    }

    /** Status transaksi mengikuti item yang paling belum selesai. Panggil setelah baris transaksinya dikunci. */
    public function refreshStatus(): void
    {
        $statuses = $this->items()->pluck('item_status');

        $this->update(['status' => match (true) {
            $statuses->contains(BorrowingItemStatus::Issued) => BorrowingStatus::Active,
            $statuses->contains(BorrowingItemStatus::ReturnReceived) => BorrowingStatus::ReturnReceived,
            $statuses->contains(BorrowingItemStatus::InspectionPending) => BorrowingStatus::InspectionPending,
            $statuses->contains(BorrowingItemStatus::FollowUp) => BorrowingStatus::FollowUp,
            default => BorrowingStatus::Completed,
        }]);
    }

    /**
     * Unit yang masih berlaku: semua selama belum ada keputusan, lalu hanya yang disetujui.
     *
     * @return Collection<int, BorrowingItem>
     */
    public function grantedItems(): Collection
    {
        $undecided = in_array($this->status, [BorrowingStatus::PendingApproval, BorrowingStatus::Rejected, BorrowingStatus::Cancelled], true);

        return $undecided ? $this->items : $this->items->reject(fn (BorrowingItem $item): bool => $item->item_status === BorrowingItemStatus::Rejected);
    }

    /**
     * Catatan kelengkapan tiap unit beserta hasilnya, termasuk yang tidak ikut diserahkan. Unit dengan isi yang sama digabung.
     *
     * @return array<string, string> [nomor unit yang diringkas => kelengkapan]
     */
    public function componentLines(): array
    {
        return $this->items->toBase()->filter(fn (BorrowingItem $item): bool => $item->components->isNotEmpty())
            ->groupBy(fn (BorrowingItem $item): string => $item->components->map->detail()->implode(', '))
            ->mapWithKeys(fn (Collection $same, string $text): array => [Ringkas::nomor($same->pluck('asset.inventory_number')) => $text])->all();
    }

    /** Pinjaman yang disetujui sebagian, misal ["Tablet: diminta 5, disetujui 3"]. */
    public function shortages(): array
    {
        if ($this->isRequest()) {
            return [];
        }

        $granted = $this->grantedItems()->countBy(fn (BorrowingItem $item): string => $item->groupKey());

        return $this->items->groupBy(fn (BorrowingItem $item): string => $item->groupKey())
            ->filter(fn (Collection $items, string $key): bool => $items->count() > ($granted[$key] ?? 0))
            ->map(fn (Collection $items, string $key): string => "{$items->first()->studentName()}: diminta {$items->count()}, disetujui ".($granted[$key] ?? 0))
            ->values()->all();
    }

    /** Ringkasan untuk petugas, misal "2x Laptop ACER, Projector" atau "3 roll Kabel UTP". */
    public function itemSummary(): string
    {
        return self::summary($this->itemLines());
    }

    /** Ringkasan untuk siswa, memakai nama kelompok. */
    public function studentSummary(): string
    {
        return self::summary($this->itemLines(forStudent: true));
    }

    /** Judul kartu Pinjaman saya: "2x LAN Tester, 3x Switch". Yang tidak disetujui disebut di shortages(). */
    public function studentTitle(): string
    {
        $lines = $this->itemLines(forStudent: true);
        $given = array_filter($lines, fn (array $line): bool => $line['unit'] !== 0);

        return implode(', ', array_map(fn (array $line): string => "{$line['jumlah']} {$line['nama']}", $given ?: $lines));
    }

    /**
     * Satu baris per nama barang beserta unitnya. Untuk petugas, unit satu kelompok dipecah per jenis setelah disetujui.
     *
     * @return list<array{unit: ?int, jumlah: string, nama: string, items: Collection<int, BorrowingItem>, kurang: ?string}> unit null untuk alur Minta
     */
    public function itemLines(bool $forStudent = false): array
    {
        if ($this->isRequest()) {
            return $this->items->map(fn (BorrowingItem $item): array => [
                'unit' => null, 'jumlah' => $item->quantityLabel(), 'nama' => $item->studentName(), 'items' => collect([$item]), 'kurang' => null,
            ])->values()->all();
        }

        $names = $this->itemNames($forStudent);
        $granted = $this->grantedItems();
        $lines = [];

        foreach ($this->items->toBase()->groupBy(fn (BorrowingItem $item): string => $item->groupKey()) as $items) {
            $given = $items->whereIn('id', $granted->pluck('id'));

            foreach (($given->isEmpty() ? $items->take(1) : $given)->groupBy(fn (BorrowingItem $item): string => $names[$item->id]) as $name => $same) {
                $count = $given->isEmpty() ? 0 : $same->count();
                $lines[] = ['unit' => $count, 'jumlah' => "{$count}x", 'nama' => (string) $name, 'items' => $same, 'kurang' => null];
            }

            if ($given->count() < $items->count()) {
                $lines[array_key_last($lines)]['kurang'] = "diminta {$items->count()}, disetujui {$given->count()}";
            }
        }

        return $lines;
    }

    /**
     * Nama tiap barang di transaksi ini. Dua jenis yang namanya kembar diberi spesifikasinya.
     *
     * @return array<int, string> [borrowing_item_id => nama]
     */
    public function itemNames(bool $forStudent = false): array
    {
        $byGroup = fn (BorrowingItem $item): bool => $item->kelompok_snapshot !== null && ($forStudent || $item->asset_id === null);
        $names = Ringkas::daftarNama($this->items->reject($byGroup)->pluck('catalogItem'));

        return $this->items->mapWithKeys(fn (BorrowingItem $item): array => [
            $item->id => $byGroup($item) ? $item->kelompok_snapshot : $names[$item->catalog_item_id],
        ])->all();
    }

    /** @param  list<array{unit: ?int, jumlah: string, nama: string, items: Collection<int, BorrowingItem>, kurang: ?string}>  $lines */
    private static function summary(array $lines): string
    {
        return implode(', ', array_map(fn (array $line): string => ($line['unit'] === null || $line['unit'] > 1 ? "{$line['jumlah']} " : '')
            .$line['nama'].($line['kurang'] === null ? '' : " ({$line['kurang']})"), $lines));
    }

    /**
     * Jumlah tiap tab menu Pengajuan, satu kueri agregat. Syaratnya sama dengan scope di bawah.
     *
     * @return array<string, int>
     */
    public static function tabCounts(): array
    {
        $item = fn (string $status): string => "EXISTS (SELECT 1 FROM borrowing_items item WHERE item.borrowing_id = borrowings.id AND item.item_status = '{$status}')";

        $row = static::query()->toBase()
            ->selectRaw('count(*) AS semua')
            ->selectRaw('count(*) FILTER (WHERE status = ?) AS persetujuan', [BorrowingStatus::PendingApproval->value])
            ->selectRaw('count(*) FILTER (WHERE status = ?) AS siap', [BorrowingStatus::Approved->value])
            ->selectRaw('count(*) FILTER (WHERE status = ?) AS dipinjam', [BorrowingStatus::Active->value])
            ->selectRaw('count(*) FILTER (WHERE approved_due_at < ? AND '.$item(BorrowingItemStatus::Issued->value).') AS lewat', [now()->format('Y-m-d H:i:s')])
            ->selectRaw('count(*) FILTER (WHERE '.$item(BorrowingItemStatus::FollowUp->value).') AS tindak_lanjut')
            ->first();

        return array_map('intval', (array) $row);
    }

    /** Lewat tenggat dan masih ada unit yang belum diterima. */
    #[Scope]
    protected function overdue(Builder $query): void
    {
        $query->where('approved_due_at', '<', now())
            ->whereHas('items', fn (Builder $items) => $items->where('item_status', BorrowingItemStatus::Issued));
    }

    /** Ada unit yang kerusakannya belum selesai. */
    #[Scope]
    protected function needsFollowUp(Builder $query): void
    {
        $query->whereHas('items', fn (Builder $items) => $items->where('item_status', BorrowingItemStatus::FollowUp));
    }

    #[Scope]
    protected function unfinished(Builder $query): void
    {
        $query->whereNotIn('status', [BorrowingStatus::Rejected, BorrowingStatus::Cancelled, BorrowingStatus::Completed]);
    }

    /** Memakai tenggat yang berlaku: yang disetujui, atau yang diminta selama belum ada keputusan. */
    #[Scope]
    protected function dueBetween(Builder $query, CarbonInterface $from, CarbonInterface $until): void
    {
        $query->whereRaw('COALESCE(approved_due_at, requested_due_at) BETWEEN ? AND ?', [
            $from->format('Y-m-d H:i:s'), $until->format('Y-m-d H:i:s'),
        ]);
    }

    /** Ada unit yang diterima setelah tenggat yang disetujui. */
    #[Scope]
    protected function returnedLate(Builder $query): void
    {
        $query->whereExists(fn ($inspections) => $inspections->selectRaw('1')
            ->from('inspections')
            ->join('borrowing_items', 'borrowing_items.id', '=', 'inspections.borrowing_item_id')
            ->whereColumn('borrowing_items.borrowing_id', 'borrowings.id')
            ->where('inspections.inspection_type', InspectionType::Return->value)
            ->whereColumn('inspections.received_at', '>', 'borrowings.approved_due_at'));
    }

    /** Pernah ada hasil pemeriksaan rusak, walau asetnya sudah diperbaiki. */
    #[Scope]
    protected function everDamaged(Builder $query): void
    {
        $query->whereHas('items.returnInspection', fn (Builder $inspection) => $inspection->where('overall_result', InspectionResult::Damaged));
    }

    /** Tiap kata harus cocok di transaksi ini: nomornya, siswanya, atau barangnya. "Budi switch" menemukan switch yang dipinjam Budi. */
    #[Scope]
    protected function search(Builder $query, ?string $term): void
    {
        foreach (KataCari::pisah($term) as $kata) {
            $like = KataCari::pola($kata);

            $query->where(fn (Builder $query) => $query
                ->where('transaction_number', 'ilike', $like)
                ->orWhereHas('user', fn (Builder $user) => $user->where(fn (Builder $user) => $user
                    ->where('name', 'ilike', $like)
                    ->orWhere('class_name', 'ilike', $like)
                    ->orWhere('student_number', 'ilike', $like)))
                ->orWhereHas('items', fn (Builder $items) => $items->where(fn (Builder $items) => $items
                    ->whereHas('catalogItem', fn (Builder $catalog) => $catalog->matching($kata))
                    ->orWhere('kelompok_snapshot', 'ilike', $like)
                    ->orWhereHas('asset', fn (Builder $asset) => $asset->where('inventory_number', 'ilike', $like)))));
        }
    }
}
