<?php

namespace App\Services;

use App\Enums\BorrowingItemStatus;
use App\Enums\ComponentStatus;
use App\Enums\FollowUpStatus;
use App\Exceptions\WorkflowException;
use App\Models\Asset;
use App\Models\Borrowing;
use App\Models\BorrowingComponent;
use App\Models\BorrowingItem;
use App\Models\User;
use App\Notifications\KelengkapanBelumKembali;
use App\Notifications\KelengkapanSelesai;
use App\Support\Demo\RuangScope;
use App\Support\Kelengkapan;
use App\Support\Kunci;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Kelengkapan alat: dicatat saat diserahkan, dicek saat kembali, dan diselesaikan bila kurang.
 *
 * issue(), check(), dan refuseUnresolved() dipanggil BorrowingWorkflow setelah transaksi, item, dan asetnya dikunci.
 */
class LoanComponents
{
    public function __construct(private AuditLogger $audit, private Pemberitahuan $kabar) {}

    /**
     * Isi awal jendela Serahkan. Yang terakhir ditutup tanpa kelengkapan, atau rusak dan belum diganti, mulai dari jumlah yang benar-benar masih ada,
     * supaya peminjam berikutnya tidak menanggungnya.
     *
     * @param  SupportCollection<int, BorrowingItem>  $items  dengan catalogItem
     * @return array<int, list<array{nama: string, jumlah: int, bawaan: int, catatan: ?string}>> [borrowing_item_id => kelengkapan]
     */
    public function defaults(SupportCollection $items): array
    {
        $missing = $this->missing($items->pluck('asset_id')->filter()->all());

        return $items->mapWithKeys(fn (BorrowingItem $item): array => [
            $item->id => array_map(function (array $part) use ($item, $missing): array {
                ['sisa' => $left, 'rusak' => $damaged] = $missing[$item->asset_id][Kunci::dari($part['nama'])] ?? ['sisa' => null, 'rusak' => false];

                return [...$part, 'bawaan' => min($part['jumlah'], $left ?? $part['jumlah']), 'catatan' => match (true) {
                    $left === null || $left >= $part['jumlah'] => null,
                    $damaged && $left === 0 => 'Terakhir tercatat rusak, belum diganti',
                    $damaged => "Terakhir tercatat hanya {$left} yang baik",
                    $left === 0 => 'Terakhir tercatat tidak ada',
                    default => "Terakhir tercatat hanya {$left}",
                }];
            }, $item->catalogItem->kelengkapan ?? []),
        ])->all();
    }

    /**
     * Menyimpan salinan yang benar-benar diserahkan (BR-042).
     *
     * @param  SupportCollection<int, BorrowingItem>  $items
     * @param  array<int, list<array{nama: string, jumlah: int|string}>>  $given  [borrowing_item_id => kelengkapan], tanpa kunci berarti isi awalnya
     */
    public function issue(SupportCollection $items, array $given): void
    {
        foreach ($this->defaults($items) as $id => $defaults) {
            $template = array_column($defaults, 'jumlah', 'nama');
            $parts = Kelengkapan::rapikan($given[$id] ?? array_map(fn (array $part): array => ['nama' => $part['nama'], 'jumlah' => $part['bawaan']], $defaults), minimal: 0);

            foreach ($parts as $part) {
                BorrowingComponent::create([
                    'borrowing_item_id' => $id,
                    'component_name_snapshot' => $part['nama'],
                    'required_quantity' => $template[$part['nama']] ?? $part['jumlah'],
                    'issued_quantity' => $part['jumlah'],
                    // Yang tidak ikut diserahkan tidak ditagih.
                    'verification_status' => $part['jumlah'] === 0 ? ComponentStatus::Matched : ComponentStatus::Pending,
                ]);
            }
        }
    }

    /**
     * Mengecek kelengkapan unit yang baru diterima. Tiap kelengkapan harus punya hasil, tidak ada yang dianggap belum kembali diam-diam.
     *
     * @param  Collection<int, BorrowingItem>  $items  dengan asset
     * @param  array<int, array{status?: ComponentStatus|string|null, kembali?: int|string|null, catatan?: ?string}>  $results  [borrowing_component_id => hasil]
     * @return list<string> yang belum selesai, misal "PIKAT-PERA-063: Adaptor belum kembali"
     */
    public function check(Borrowing $borrowing, Collection $items, array $results, User $actor): array
    {
        $components = BorrowingComponent::query()->whereIn('borrowing_item_id', $items->modelKeys())->where('issued_quantity', '>', 0)
            ->orderBy('id')->lockForUpdate()->get();

        foreach ($components as $component) {
            $label = "{$items->find($component->borrowing_item_id)->asset->inventory_number}: {$component->component_name_snapshot}";
            $result = $results[$component->id] ?? [];
            $status = $result['status'] ?? null;
            $status = $status instanceof ComponentStatus ? $status : ComponentStatus::tryFrom((string) $status);
            $notes = trim((string) ($result['catatan'] ?? ''));

            if (! in_array($status, [ComponentStatus::Matched, ...ComponentStatus::unresolved()], true)) {
                throw new WorkflowException("{$label} belum dicek. Centang bila lengkap, atau pilih Belum kembali atau Rusak.");
            }

            if ($status === ComponentStatus::Damaged && $notes === '') {
                throw new WorkflowException("{$label} rusak. Tulis catatan kerusakannya.");
            }

            $returned = $status === ComponentStatus::Matched ? $component->issued_quantity
                : filter_var($result['kembali'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => $component->issued_quantity - 1]]);

            if ($returned === false) {
                throw new WorkflowException("{$label}, jumlah yang kembali harus 0 sampai ".($component->issued_quantity - 1).'. Centang bila semuanya kembali.');
            }

            $component->update([
                'verification_status' => $status,
                'returned_quantity' => $returned,
                'notes' => $status === ComponentStatus::Damaged ? $notes : null,
            ]);
        }

        $open = $components->filter->isUnresolved()->values();

        if ($open->isNotEmpty()) {
            $this->kabar->ke($borrowing->user_id, new KelengkapanBelumKembali($borrowing, $open), $actor);
        }

        return $open->map(fn (BorrowingComponent $component): string => "{$items->find($component->borrowing_item_id)->asset->inventory_number}: {$component->problem()}")->all();
    }

    /** Unit tidak boleh tersedia lagi selama kelengkapannya belum selesai. */
    public function refuseUnresolved(BorrowingItem $item, Asset $asset): void
    {
        $open = BorrowingComponent::query()->where('borrowing_item_id', $item->id)->unresolved()->orderBy('id')->lockForUpdate()->get();

        if ($open->isNotEmpty()) {
            throw new WorkflowException("{$asset->inventory_number}: ".$open->map->problem()->implode(', ').'. Selesaikan dulu lewat Kelengkapan, lalu periksa unitnya.');
        }
    }

    /**
     * Terima susulan: siswa membawa kelengkapannya.
     *
     * @param  array<int, int|string>  $ids
     */
    public function receiveLate(Borrowing $borrowing, User $actor, array $ids): int
    {
        return $this->settle($borrowing, $actor, $ids, null);
    }

    /**
     * Tutup tanpa kelengkapan. Tidak ada denda dan tidak ada kewajiban mengganti (BR-067).
     *
     * @param  array<int, int|string>  $ids
     */
    public function close(Borrowing $borrowing, User $actor, array $ids, ?string $reason): int
    {
        $reason = trim((string) $reason);

        if ($reason === '') {
            Gate::forUser($actor)->authorize('process', Borrowing::class);

            throw new WorkflowException('Alasan menutup tanpa kelengkapan wajib diisi.');
        }

        return $this->settle($borrowing, $actor, $ids, $reason);
    }

    /**
     * Mencatat kelengkapan satu unit sebagai rusak. Dipanggil BorrowingWorkflow::reportDamage() setelah transaksi, item, dan asetnya dikunci.
     *
     * @param  array<int, int>  $ids
     * @return Collection<int, BorrowingComponent>
     */
    public function confirmDamage(Borrowing $borrowing, BorrowingItem $item, Asset $asset, User $actor, array $ids): Collection
    {
        $open = BorrowingComponent::query()->where('borrowing_item_id', $item->id)->unresolved()->orderBy('id')->lockForUpdate()->get();
        [$damaged, $absent] = $open->partition(fn (BorrowingComponent $component): bool => $component->verification_status === ComponentStatus::Damaged);
        $names = fn (Collection $components): string => $components->pluck('component_name_snapshot')->implode(', ');

        if ($open->only($ids)->count() !== count($ids)) {
            throw new WorkflowException('Ada kelengkapan yang sudah diselesaikan. Muat ulang halaman.');
        }

        if ($absent->isNotEmpty()) {
            throw new WorkflowException("{$asset->inventory_number}: {$names($absent)} belum kembali. Terima susulan atau tutup dulu, lalu laporkan yang rusak.");
        }

        if ($damaged->except($ids)->isNotEmpty()) {
            throw new WorkflowException("{$asset->inventory_number}: {$names($damaged->except($ids))} juga rusak. Pilih sekalian, supaya menjadi satu laporan.");
        }

        $problems = $damaged->map(fn (BorrowingComponent $component): string => "{$asset->inventory_number}: {$component->problem()}")->values()->all();
        $damaged->each->update(['verification_status' => ComponentStatus::DamagedConfirmed, 'resolved_by' => $actor->id, 'resolved_at' => now()]);
        $this->audit->record('borrowing.components_reported', $borrowing, $actor, ['components' => $problems], ['status' => ComponentStatus::DamagedConfirmed->value]);

        return $damaged->values();
    }

    /** @param  Collection<int, BorrowingComponent>  $components  yang baru diselesaikan, dengan hasil yang sama */
    public function notifySettled(Borrowing $borrowing, Collection $components, User $actor): void
    {
        $this->kabar->ke($borrowing->user_id, new KelengkapanSelesai($borrowing, $components, $this->outstanding($borrowing->user)->isEmpty()), $actor);
    }

    /** @return Collection<int, BorrowingComponent> penyebab aset ini masih diperbaiki, jadi penggantinya ditanyakan saat asetnya layak lagi */
    public function awaitingReplacement(Asset $asset, bool $lock = false): Collection
    {
        return BorrowingComponent::query()->where('verification_status', ComponentStatus::DamagedConfirmed)->whereNull('replaced_at')
            ->whereIn('borrowing_item_id', $asset->followUps()->reorder()->whereIn('status', FollowUpStatus::unresolved())->select('borrowing_item_id'))
            ->orderBy('id')->when($lock, fn (Builder $query) => $query->lockForUpdate())->get();
    }

    /**
     * Dipanggil FollowUps::resolve(). Yang belum ada penggantinya tetap mulai dari jumlah yang masih baik di Serahkan berikutnya.
     *
     * @param  array<int, mixed>  $answers  [borrowing_component_id => sudah ada penggantinya]
     * @return array<string, bool> [nama => sudah diganti]
     */
    public function settleReplacements(Asset $asset, array $answers): array
    {
        $settled = [];

        foreach ($this->awaitingReplacement($asset, lock: true) as $component) {
            $replaced = filter_var($answers[$component->id] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

            if (blank($answers[$component->id] ?? null) || $replaced === null) {
                throw new WorkflowException("{$component->component_name_snapshot} dilaporkan rusak. Pilih dulu apakah penggantinya sudah ada.");
            }

            $component->update(['replaced_at' => $replaced ? now() : null]);
            $settled[$component->component_name_snapshot] = $replaced;
        }

        return $settled;
    }

    /** @return Collection<int, BorrowingComponent> kewajiban siswa yang belum selesai, dari semua transaksinya */
    public function outstanding(User $student): Collection
    {
        return BorrowingComponent::query()->unresolved()
            ->whereHas('borrowingItem', fn (Builder $item) => $item->where('borrower_id', $student->id))
            ->with(['borrowingItem.borrowing', 'borrowingItem.asset', 'borrowingItem.catalogItem'])->orderBy('id')->get();
    }

    /** @param  array<int, int|string>  $ids */
    private function settle(Borrowing $borrowing, User $actor, array $ids, ?string $reason): int
    {
        Gate::forUser($actor)->authorize('process', Borrowing::class);

        $ids = array_values(array_unique(array_map('intval', $ids)));

        if ($ids === []) {
            throw new WorkflowException('Pilih minimal satu kelengkapan.');
        }

        return DB::transaction(function () use ($borrowing, $actor, $ids, $reason): int {
            // Urutan kunci sama dengan BorrowingWorkflow: transaksi, item, aset, lalu kelengkapan.
            $borrowing = Borrowing::query()->lockForUpdate()->findOrFail($borrowing->id);
            $items = $borrowing->items()->whereHas('components', fn (Builder $components) => $components->whereKey($ids))
                ->whereIn('item_status', BorrowingItemStatus::awaitingInspection())->lockForUpdate()->get();
            Asset::query()->whereKey($items->pluck('asset_id'))->orderBy('id')->lockForUpdate()->get();
            $components = BorrowingComponent::query()->whereKey($ids)->whereIn('borrowing_item_id', $items->modelKeys())->unresolved()
                ->orderBy('id')->lockForUpdate()->get();

            if ($components->count() !== count($ids)) {
                throw new WorkflowException('Ada kelengkapan yang sudah diselesaikan. Muat ulang halaman.');
            }

            $components->load('borrowingItem.asset');
            $problems = $components->map(fn (BorrowingComponent $component): string => "{$component->borrowingItem->asset->inventory_number}: {$component->problem()}")->all();

            foreach ($components as $component) {
                $component->update([
                    'verification_status' => $reason === null ? ComponentStatus::Matched : ComponentStatus::MissingConfirmed,
                    'returned_quantity' => $reason === null ? $component->issued_quantity : $component->returned_quantity,
                    // Catatan kerusakan dari penerimaan tetap terbaca.
                    'notes' => $reason === null ? $component->notes : implode(' | ', array_filter([$component->notes, "Ditutup: {$reason}"])),
                    'resolved_by' => $actor->id,
                    'resolved_at' => now(),
                ]);
            }

            $this->audit->record($reason === null ? 'borrowing.components_received' : 'borrowing.components_closed', $borrowing, $actor,
                ['components' => $problems],
                ['status' => $components->first()->verification_status->value, ...($reason === null ? [] : ['reason' => $reason])],
            );
            $this->notifySettled($borrowing, $components, $actor);

            return $components->count();
        });
    }

    /**
     * Kelengkapan yang catatan terakhirnya ditutup tanpa barangnya, atau rusak dan belum diganti. Unitnya dipakai bersama semua ruang demo.
     *
     * @param  array<int, int>  $assets
     * @return array<int, array<string, array{sisa: int, rusak: bool}>> [asset_id => [kunci nama => jumlah yang masih baik]]
     */
    private function missing(array $assets): array
    {
        $last = [];

        // Yang tidak ikut diserahkan (0) bukan catatan baru, jadi keterangannya bertahan sampai kelengkapannya benar-benar diserahkan lagi.
        $rows = BorrowingComponent::query()->withoutGlobalScope(RuangScope::class)->toBase()
            ->join('borrowing_items', 'borrowing_items.id', '=', 'borrowing_components.borrowing_item_id')
            ->whereIn('borrowing_items.asset_id', $assets)->where('borrowing_components.issued_quantity', '>', 0)
            ->orderBy('borrowing_components.id')
            ->get(['borrowing_items.asset_id', 'component_name_snapshot', 'verification_status', 'returned_quantity', 'replaced_at']);

        foreach ($rows as $row) {
            $damaged = $row->verification_status === ComponentStatus::DamagedConfirmed->value;
            $absent = $row->verification_status === ComponentStatus::MissingConfirmed->value || ($damaged && $row->replaced_at === null);
            $last[$row->asset_id][Kunci::dari($row->component_name_snapshot)] = $absent ? ['sisa' => (int) $row->returned_quantity, 'rusak' => $damaged] : null;
        }

        return array_map(fn (array $parts): array => array_filter($parts), $last);
    }
}
