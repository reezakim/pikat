<?php

namespace App\Services;

use App\Enums\ApprovalDecision;
use App\Enums\BorrowingItemStatus;
use App\Enums\BorrowingStatus;
use App\Enums\ConditionStatus;
use App\Enums\ExtensionStatus;
use App\Enums\InspectionResult;
use App\Enums\InspectionType;
use App\Enums\OperationalStatus;
use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Models\Asset;
use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Models\CatalogItem;
use App\Models\User;
use App\Notifications\PengajuanBaru;
use App\Notifications\PengajuanDisetujui;
use App\Notifications\PengajuanDitolak;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Satu-satunya tempat yang mengubah status peminjaman. Alur Minta ada di ConsumableWorkflow, kecuali penolakan.
 *
 * Urutan kunci selalu sama: transaksi, lalu item, lalu aset (urut id), supaya tidak saling mengunci.
 */
class BorrowingWorkflow
{
    public function __construct(
        private AuditLogger $audit,
        private CatalogStatus $status,
        private SanctionService $sanctions,
        private FollowUps $followUps,
        private Pemberitahuan $kabar,
    ) {}

    /**
     * Satu siswa paling banyak memegang satu unit per barang. Lewat batas jam hanya butuh konfirmasi.
     *
     * @param  array<int, int>  $quantities  [catalog_item_id => jumlah unit]
     */
    public function request(
        User $student,
        string $purpose,
        CarbonInterface $dueAt,
        array $quantities,
        bool $confirmAfterCutoff = false,
    ): Borrowing {
        Gate::forUser($student)->authorize('create', Borrowing::class);

        $purpose = trim($purpose);

        if ($purpose === '') {
            throw new WorkflowException('Tujuan peminjaman wajib diisi.');
        }

        if ($dueAt->isPast()) {
            throw new WorkflowException(__('peminjaman.galat_setelah_sekarang'));
        }

        if ($quantities === []) {
            throw new WorkflowException('Keranjang masih kosong. Pilih minimal satu barang.');
        }

        // Di luar transaksi pengajuan: waktu mulai sanksi harus tersimpan walau pengajuannya ditolak.
        $this->sanctions->refuseIfBlocked($student);

        try {
            return $this->createRequest($student, $purpose, $dueAt, $quantities, $confirmAfterCutoff);
        } catch (UniqueConstraintViolationException $exception) {
            // Indeks unik menangkap permintaan yang lolos bersamaan.
            if (! str_contains($exception->getMessage(), 'borrowing_items_one_per_borrower_unique')) {
                throw $exception;
            }

            $this->refuseHeld($student, CatalogItem::query()->whereKey(array_keys($quantities))->get());

            throw new WorkflowException('Barang ini baru saja kamu ajukan. Maksimal 1 unit per barang.');
        }
    }

    /** @param  array<int, int>  $quantities */
    private function createRequest(User $student, string $purpose, CarbonInterface $dueAt, array $quantities, bool $confirmAfterCutoff): Borrowing
    {
        return DB::transaction(function () use ($student, $purpose, $dueAt, $quantities, $confirmAfterCutoff): Borrowing {
            // Dua klik cepat dari siswa yang sama diproses bergantian.
            User::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();

            $catalog = CatalogItem::query()->listed()->withAvailableCount()
                ->whereKey(array_keys($quantities))->get()->keyBy('id');

            foreach ($quantities as $id => $quantity) {
                $item = $catalog->get($id) ?? throw new WorkflowException('Ada barang yang sudah tidak dapat dipinjam. Muat ulang katalog.');

                if ($quantity < 1) {
                    throw new WorkflowException("Jumlah {$item->name} minimal 1.");
                }

                if ($quantity > 1) {
                    throw new WorkflowException("Maksimal 1 {$item->name} per siswa. Hapus dari keranjang, lalu pilih lagi.");
                }
            }

            $this->refuseHeld($student, $catalog);

            foreach ($quantities as $id => $quantity) {
                $item = $catalog[$id];

                if ($quantity > $item->available_count) {
                    throw new WorkflowException("{$item->name} hanya tersedia {$item->available_count} unit.");
                }
            }

            $requestedAt = now();
            $late = $catalog->filter(fn (CatalogItem $item): bool => $item->isAfterCutoff($requestedAt));

            if ($late->isNotEmpty() && ! $confirmAfterCutoff) {
                throw new WorkflowException($late->map(fn (CatalogItem $item): string => $item->cutoffWarning())->implode(' ')
                    .' Centang "Ajukan tetap" bila tetap ingin mengajukan.');
            }

            $borrowing = Borrowing::create([
                'transaction_number' => 'BARU-'.Str::ulid(),
                'user_id' => $student->id,
                'purpose' => $purpose,
                'requested_at' => $requestedAt,
                'requested_due_at' => $dueAt,
                'status' => BorrowingStatus::PendingApproval,
            ]);

            $date = now(config('pikat.display_timezone'))->format('Ymd');
            $borrowing->update(['transaction_number' => sprintf('PJM-%s-%04d', $date, $borrowing->id)]);

            foreach ($quantities as $id => $quantity) {
                $borrowing->items()->create([
                    'catalog_item_id' => $id,
                    'tracking_mode_snapshot' => $catalog[$id]->tracking_mode,
                    'quantity_requested' => $quantity,
                    'unit_snapshot' => $catalog[$id]->unit,
                    'item_status' => BorrowingItemStatus::Requested,
                    'after_cutoff' => $late->has($id),
                ]);
            }

            $this->audit->record('borrowing.requested', $borrowing, $student, null, [
                'transaction_number' => $borrowing->transaction_number,
                'status' => $borrowing->status->value,
                'items' => $quantities,
                'after_cutoff' => $late->keys()->all(),
            ]);

            $this->kabar->kePeran(RoleName::Toolman, new PengajuanBaru($borrowing), $student);

            return $borrowing;
        });
    }

    /**
     * Menyetujui seluruh transaksi. Aset belum menjadi "dipinjam" (BR-024).
     *
     * @param  array<int, int>  $allocations  [borrowing_item_id => asset_id]
     */
    public function approve(Borrowing $borrowing, User $actor, array $allocations, CarbonInterface $approvedDueAt): Borrowing
    {
        $this->authorizeProcessing($actor);

        if ($approvedDueAt->isPast()) {
            throw new WorkflowException(__('peminjaman.galat_disetujui_setelah_sekarang'));
        }

        try {
            return DB::transaction(function () use ($borrowing, $actor, $allocations, $approvedDueAt): Borrowing {
                $borrowing = $this->lock($borrowing, BorrowingStatus::PendingApproval, 'Pengajuan ini sudah diproses.');
                $this->refuseRequest($borrowing);

                $items = $borrowing->items()->lockForUpdate()->get();

                foreach ($items as $item) {
                    if (empty($allocations[$item->id])) {
                        throw new WorkflowException('Pilih unit untuk setiap barang sebelum menyetujui.');
                    }
                }

                $chosen = $items->map(fn (BorrowingItem $item) => (int) $allocations[$item->id]);

                if ($chosen->duplicates()->isNotEmpty()) {
                    throw new WorkflowException('Satu unit tidak boleh dipilih dua kali.');
                }

                $assets = $this->lockAssets($chosen->all());

                foreach ($items as $item) {
                    $asset = $assets->get((int) $allocations[$item->id]);

                    if ($asset === null || $asset->catalog_item_id !== $item->catalog_item_id) {
                        throw new WorkflowException('Unit yang dipilih tidak sesuai dengan barang yang diminta.');
                    }

                    if ($reason = $asset->allocationBlockReason()) {
                        throw new WorkflowException("{$asset->inventory_number}: {$reason}");
                    }

                    $item->update(['asset_id' => $asset->id, 'item_status' => BorrowingItemStatus::Approved]);
                }

                $borrowing->update([
                    'status' => BorrowingStatus::Approved,
                    'approved_due_at' => $approvedDueAt,
                    'approved_by' => $actor->id,
                    'approved_at' => now(),
                ]);

                $borrowing->approvals()->create([
                    'reviewer_id' => $actor->id,
                    'decision' => ApprovalDecision::Approved,
                    'decided_at' => now(),
                ]);

                $this->auditStatus('borrowing.approved', $borrowing, $actor, BorrowingStatus::PendingApproval, [
                    'approved_due_at' => $approvedDueAt->toIso8601String(),
                    'assets' => $assets->pluck('inventory_number')->values()->all(),
                ]);

                $this->kabar->ke($borrowing->user_id, new PengajuanDisetujui($borrowing), $actor);

                return $borrowing;
            });
        } catch (UniqueConstraintViolationException) {
            throw new WorkflowException('Unit ini baru saja dialokasikan ke pengajuan lain. Pilih unit lain.');
        }
    }

    public function reject(Borrowing $borrowing, User $actor, ?string $reason): Borrowing
    {
        $this->authorizeProcessing($actor);

        $reason = trim((string) $reason);

        if ($reason === '') {
            throw new WorkflowException('Alasan penolakan wajib diisi supaya siswa tahu langkah berikutnya.');
        }

        return DB::transaction(function () use ($borrowing, $actor, $reason): Borrowing {
            $borrowing = $this->lock($borrowing, BorrowingStatus::PendingApproval, 'Pengajuan ini sudah diproses.');

            $borrowing->items()->update(['item_status' => BorrowingItemStatus::Rejected]);
            $borrowing->update(['status' => BorrowingStatus::Rejected, 'rejection_reason' => $reason]);
            $borrowing->approvals()->create([
                'reviewer_id' => $actor->id,
                'decision' => ApprovalDecision::Rejected,
                'reason' => $reason,
                'decided_at' => now(),
            ]);

            $this->auditStatus('borrowing.rejected', $borrowing, $actor, BorrowingStatus::PendingApproval, ['reason' => $reason]);
            $this->kabar->ke($borrowing->user_id, new PengajuanDitolak($borrowing), $actor);

            return $borrowing;
        });
    }

    /** Serah-terima fisik. Di sinilah aset menjadi "dipinjam" (BR-040). */
    public function checkout(Borrowing $borrowing, User $actor, ?string $notes = null): Borrowing
    {
        $this->authorizeProcessing($actor);

        return DB::transaction(function () use ($borrowing, $actor, $notes): Borrowing {
            $borrowing = $this->lock($borrowing, BorrowingStatus::Approved, 'Transaksi ini tidak sedang menunggu diambil.');
            $this->refuseRequest($borrowing);

            $items = $borrowing->items()->lockForUpdate()->get();
            $assets = $this->lockAssets($items->pluck('asset_id')->all());

            foreach ($items as $item) {
                $asset = $assets->get($item->asset_id);

                // BR-023: kelayakan diperiksa ulang saat serah-terima.
                if ($reason = $asset->eligibilityBlockReason()) {
                    throw new WorkflowException("{$asset->inventory_number}: {$reason}");
                }

                $asset->update(['operational_status' => OperationalStatus::Borrowed]);
                $item->update(['item_status' => BorrowingItemStatus::Issued, 'quantity_issued' => 1]);
                $item->inspections()->create([
                    'inspection_type' => InspectionType::Checkout,
                    'inspected_by' => $actor->id,
                    'completed_at' => now(),
                    'condition_status' => $asset->condition_status,
                    'notes' => filled($notes) ? trim($notes) : null,
                ]);
            }

            $borrowing->update(['status' => BorrowingStatus::Active]);

            $this->auditStatus('borrowing.checked_out', $borrowing, $actor, BorrowingStatus::Approved, [
                'assets' => $assets->pluck('inventory_number')->values()->all(),
            ]);

            return $borrowing;
        });
    }

    /**
     * Penerimaan fisik. Aset belum tersedia sampai pemeriksaan selesai (BR-051).
     *
     * @param  array<int, int|string>  $itemIds
     */
    public function receive(Borrowing $borrowing, User $actor, array $itemIds): Borrowing
    {
        $this->authorizeProcessing($actor);

        $itemIds = array_values(array_unique(array_map('intval', $itemIds)));

        if ($itemIds === []) {
            throw new WorkflowException('Pilih minimal satu unit yang diterima.');
        }

        return DB::transaction(function () use ($borrowing, $actor, $itemIds): Borrowing {
            $borrowing = Borrowing::query()->lockForUpdate()->findOrFail($borrowing->id);
            $before = $borrowing->status;

            // Permintaan yang diajukan tepat waktu diputuskan dulu, baru keterlambatannya dinilai.
            if ($borrowing->extensions()->where('status', ExtensionStatus::Pending)->exists()) {
                throw new WorkflowException('Ada permintaan tambah waktu yang belum diputuskan. Putuskan dulu.');
            }

            $items = $borrowing->items()->whereKey($itemIds)->lockForUpdate()->get();

            if ($items->count() !== count($itemIds)
                || $items->contains(fn (BorrowingItem $item) => $item->item_status !== BorrowingItemStatus::Issued)) {
                throw new WorkflowException('Ada unit yang tidak sedang dipinjam pada transaksi ini. Muat ulang halaman.');
            }

            $assets = $this->lockAssets($items->pluck('asset_id')->all());
            // Tanpa pecahan detik, sama dengan yang tersimpan, supaya penilaian terlambat konsisten.
            $receivedAt = now()->startOfSecond();

            foreach ($items as $item) {
                $assets->get($item->asset_id)->update(['operational_status' => OperationalStatus::PendingInspection]);
                $item->update(['item_status' => BorrowingItemStatus::ReturnReceived, 'quantity_returned' => 1]);
                $item->inspections()->create([
                    'inspection_type' => InspectionType::Return,
                    'received_by' => $actor->id,
                    'received_at' => $receivedAt,
                ]);
            }

            $borrowing->refreshStatus();
            $this->sanctions->registerLateReturn($borrowing);

            $this->auditStatus('borrowing.received', $borrowing, $actor, $before, [
                'assets' => $assets->pluck('inventory_number')->values()->all(),
            ]);

            return $borrowing;
        });
    }

    /** Pemeriksaan selesai. Hanya hasil layak yang membuat aset tersedia lagi (BR-054). */
    public function inspect(
        BorrowingItem $item,
        User $actor,
        InspectionResult $result,
        ConditionStatus $condition,
        ?string $notes = null,
    ): BorrowingItem {
        $this->authorizeProcessing($actor);

        $notes = filled($notes) ? trim($notes) : null;

        if ($result === InspectionResult::Passed && ! $condition->isBorrowable()) {
            throw new WorkflowException('Hasil layak hanya untuk kondisi Baik atau Kurang baik.');
        }

        if ($result === InspectionResult::Damaged && $condition !== ConditionStatus::Damaged) {
            throw new WorkflowException('Hasil rusak harus dicatat dengan kondisi Rusak berat.');
        }

        if ($result === InspectionResult::Damaged && $notes === null) {
            throw new WorkflowException('Catatan kerusakan wajib diisi supaya bisa ditindaklanjuti.');
        }

        return DB::transaction(function () use ($item, $actor, $result, $condition, $notes): BorrowingItem {
            $borrowing = Borrowing::query()->lockForUpdate()->findOrFail($item->borrowing_id);
            $before = $borrowing->status;
            $item = BorrowingItem::query()->lockForUpdate()->findOrFail($item->id);

            if (! in_array($item->item_status, [BorrowingItemStatus::ReturnReceived, BorrowingItemStatus::InspectionPending], true)) {
                throw new WorkflowException('Unit ini tidak sedang menunggu pemeriksaan.');
            }

            $asset = $this->lockAssets([$item->asset_id])->first();
            $passed = $result === InspectionResult::Passed;

            $item->returnInspection()->firstOrFail()->update([
                'inspected_by' => $actor->id,
                'completed_at' => now(),
                'overall_result' => $result,
                'condition_status' => $condition,
                'notes' => $notes,
            ]);

            $asset->update([
                'condition_status' => $condition,
                'operational_status' => $passed ? OperationalStatus::Ready : OperationalStatus::Maintenance,
            ]);

            $item->update(['item_status' => $passed ? BorrowingItemStatus::Completed : BorrowingItemStatus::FollowUp]);

            if (! $passed) {
                $this->followUps->open($item, $asset, $actor, (string) $notes);
            }

            $borrowing->refreshStatus();

            $this->auditStatus('borrowing.inspected', $borrowing, $actor, $before, [
                'asset' => $asset->inventory_number,
                'result' => $result->value,
                'condition' => $condition->value,
            ]);

            return $item;
        });
    }

    /** @param  Collection<int, CatalogItem>  $items */
    private function refuseHeld(User $student, Collection $items): void
    {
        $held = $this->status->heldBy($student);

        foreach ($items as $item) {
            if (isset($held[$item->id])) {
                throw new WorkflowException("Kamu masih meminjam {$item->name} ({$held[$item->id]}). Kembalikan dulu sebelum meminjam lagi.");
            }
        }
    }

    private function refuseRequest(Borrowing $borrowing): void
    {
        if ($borrowing->isRequest()) {
            throw new WorkflowException(__('peminjaman.galat_minta_tanpa_waktu_kembali'));
        }
    }

    private function authorizeProcessing(User $actor): void
    {
        Gate::forUser($actor)->authorize('process', Borrowing::class);
    }

    private function lock(Borrowing $borrowing, BorrowingStatus $expected, string $message): Borrowing
    {
        $locked = Borrowing::query()->lockForUpdate()->findOrFail($borrowing->id);

        if ($locked->status !== $expected) {
            throw new WorkflowException("{$message} Status saat ini: {$locked->status->getLabel()}.");
        }

        return $locked;
    }

    /**
     * @param  array<int, int>  $ids
     * @return Collection<int, Asset>
     */
    private function lockAssets(array $ids): Collection
    {
        return Asset::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    /** @param  array<string, mixed>  $extra */
    private function auditStatus(string $action, Borrowing $borrowing, User $actor, BorrowingStatus $before, array $extra): void
    {
        $this->audit->record($action, $borrowing, $actor,
            ['status' => $before->value],
            ['status' => $borrowing->status->value, ...$extra],
        );
    }
}
