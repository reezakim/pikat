<?php

namespace App\Services;

use App\Enums\ApprovalDecision;
use App\Enums\BorrowingItemStatus;
use App\Enums\BorrowingStatus;
use App\Enums\ConditionStatus;
use App\Enums\DamageCause;
use App\Enums\ExtensionStatus;
use App\Enums\InspectionResult;
use App\Enums\InspectionType;
use App\Enums\OperationalStatus;
use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Models\Asset;
use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Models\FollowUp;
use App\Models\User;
use App\Notifications\PengajuanBaru;
use App\Notifications\PengajuanDisetujui;
use App\Notifications\PengajuanDitolak;
use App\Support\KartuPinjam;
use App\Support\Keranjang;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Satu-satunya tempat yang mengubah status peminjaman. Alur Minta ada di ConsumableWorkflow, kecuali penolakan.
 *
 * Urutan kunci selalu sama: transaksi, lalu item, lalu aset (urut id), lalu kelengkapan, supaya tidak saling mengunci.
 */
class BorrowingWorkflow
{
    public function __construct(
        private AuditLogger $audit,
        private LoanGroups $groups,
        private SanctionService $sanctions,
        private FollowUps $followUps,
        private LoanComponents $components,
        private Pemberitahuan $kabar,
    ) {}

    /**
     * Untuk siswa jumlahnya dibatasi per kelompok barang. Lewat batas jam hanya butuh konfirmasi.
     *
     * @param  array<int, int>  $quantities  [catalog_item_id => jumlah unit], id mana pun dari kelompoknya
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

        return $this->createRequest($student, $purpose, $dueAt, $quantities, $confirmAfterCutoff);
    }

    /** @param  array<int, int>  $quantities */
    private function createRequest(User $student, string $purpose, CarbonInterface $dueAt, array $quantities, bool $confirmAfterCutoff): Borrowing
    {
        return DB::transaction(function () use ($student, $purpose, $dueAt, $quantities, $confirmAfterCutoff): Borrowing {
            // Dua klik cepat dari siswa yang sama diproses bergantian. Batas per siswa hanya dijaga oleh kunci ini,
            // jadi yang sedang dipegang harus dibaca sesudahnya.
            User::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();

            $cards = $this->groups->cards($student);
            ['jumlah' => $wanted, 'hilang' => $missing] = $this->groups->combine($quantities, $cards);

            if ($missing !== []) {
                throw new WorkflowException('Ada barang yang sudah tidak dapat dipinjam. Muat ulang katalog.');
            }

            if (min($quantities) < 1) {
                throw new WorkflowException('Jumlah tiap barang minimal 1.');
            }

            if (array_sum($quantities) > Keranjang::MAKS_BARANG) {
                throw new WorkflowException('Paling banyak '.Keranjang::MAKS_BARANG.' unit sekali ajukan. Kurangi jumlahnya, lalu ajukan sisanya nanti.');
            }

            $this->refuseAboveLimit($student, $wanted, $cards);

            foreach ($wanted as $key => $quantity) {
                if ($quantity > $cards[$key]->tersedia()) {
                    throw new WorkflowException("{$cards[$key]->nama} hanya tersedia {$cards[$key]->tersedia()} unit.");
                }
            }

            $requestedAt = now();
            $late = $cards->only(array_keys($wanted))->filter(fn (KartuPinjam $card): bool => $card->lewatBatasJam($requestedAt));

            if ($late->isNotEmpty() && ! $confirmAfterCutoff) {
                throw new WorkflowException($late->map(fn (KartuPinjam $card): string => $card->peringatanBatasJam())->implode(' ')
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

            $assigned = [];

            foreach ($wanted as $key => $quantity) {
                $card = $cards[$key];

                // Jenisnya sementara, sampai Toolman memilih unit dari kelompok yang sama. Satu baris per unit.
                foreach ($card->bagi($quantity) as $id => $share) {
                    $assigned[$id] = $share;
                    $kind = $card->jenis->find($id);

                    for ($unit = 0; $unit < $share; $unit++) {
                        $borrowing->items()->create([
                            'catalog_item_id' => $id,
                            'kelompok_snapshot' => $card->kelompok,
                            'tracking_mode_snapshot' => $kind->tracking_mode,
                            'quantity_requested' => 1,
                            'unit_snapshot' => $kind->unit,
                            'item_status' => BorrowingItemStatus::Requested,
                            'after_cutoff' => $late->has($key),
                        ]);
                    }
                }
            }

            $this->audit->record('borrowing.requested', $borrowing, $student, null, [
                'transaction_number' => $borrowing->transaction_number,
                'status' => $borrowing->status->value,
                'items' => $assigned,
                'after_cutoff' => $late->pluck('nama')->values()->all(),
            ]);

            $this->kabar->kePeran(RoleName::Toolman, new PengajuanBaru($borrowing), $student);

            return $borrowing;
        });
    }

    /**
     * Menyetujui unit yang dipilih. Baris tanpa unit berarti tidak diberikan. Aset belum menjadi "dipinjam" (BR-024).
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

                $chosen = $items->filter(fn (BorrowingItem $item): bool => ! empty($allocations[$item->id]))
                    ->mapWithKeys(fn (BorrowingItem $item): array => [$item->id => (int) $allocations[$item->id]]);

                if ($chosen->isEmpty()) {
                    throw new WorkflowException('Belum ada unit yang dipilih. Pilih minimal satu unit, atau gunakan Tolak dan tulis alasannya.');
                }

                if ($chosen->duplicates()->isNotEmpty()) {
                    throw new WorkflowException('Satu unit tidak boleh dipilih dua kali.');
                }

                // Yang menentukan adalah pemilik pengajuan, bukan petugas yang menyetujui.
                $peminjam = $borrowing->user()->firstOrFail();
                $choices = $this->groups->choices($items, $peminjam);
                $assets = $this->lockAssets($chosen->values()->all());

                foreach ($items as $item) {
                    if (! $chosen->has($item->id)) {
                        $item->update(['item_status' => BorrowingItemStatus::Rejected]);

                        continue;
                    }

                    $asset = $assets->get($chosen[$item->id]);

                    if ($asset === null || ! in_array($asset->catalog_item_id, $choices[$item->groupKey()], true)) {
                        throw new WorkflowException('Unit yang dipilih tidak sesuai dengan barang yang diminta.');
                    }

                    // Dibaca setelah asetnya dikunci, jadi tanda yang baru dipasang ikut berlaku.
                    if (! $asset->isOpenTo($peminjam)) {
                        throw new WorkflowException("{$asset->inventory_number}: Unit ini khusus Guru dan Kaprog, tidak bisa dipinjamkan ke siswa.");
                    }

                    if ($reason = $asset->allocationBlockReason()) {
                        throw new WorkflowException("{$asset->inventory_number}: {$reason}");
                    }

                    $item->update(['asset_id' => $asset->id, 'catalog_item_id' => $asset->catalog_item_id, 'item_status' => BorrowingItemStatus::Approved]);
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
                    'requested' => $items->count(),
                    'approved' => $chosen->count(),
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
            throw new WorkflowException('Alasan penolakan wajib diisi supaya peminjam tahu langkah berikutnya.');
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

    /**
     * Serah-terima fisik. Di sinilah aset menjadi "dipinjam" (BR-040).
     *
     * @param  array<int, list<array{nama: string, jumlah: int|string}>>  $components  [borrowing_item_id => kelengkapan yang ikut diserahkan]
     */
    public function checkout(Borrowing $borrowing, User $actor, ?string $notes = null, array $components = []): Borrowing
    {
        $this->authorizeProcessing($actor);

        return DB::transaction(function () use ($borrowing, $actor, $notes, $components): Borrowing {
            $borrowing = $this->lock($borrowing, BorrowingStatus::Approved, 'Transaksi ini tidak sedang menunggu diambil.');
            $this->refuseRequest($borrowing);

            // Baris yang ditolak saat disetujui sebagian tidak punya aset.
            $items = $borrowing->items()->where('item_status', BorrowingItemStatus::Approved)->with('catalogItem')->lockForUpdate()->get();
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

            $this->components->issue($items, $components);
            $borrowing->update(['status' => BorrowingStatus::Active]);

            $this->auditStatus('borrowing.checked_out', $borrowing, $actor, BorrowingStatus::Approved, [
                'assets' => $assets->pluck('inventory_number')->values()->all(),
            ]);

            return $borrowing;
        });
    }

    /**
     * Penerimaan fisik. Aset belum tersedia sampai pemeriksaan selesai (BR-051). Kelengkapan yang kurang tidak menunda
     * waktu terimanya, jadi unit yang kembali tepat waktu tidak dinilai terlambat (BR-055).
     *
     * @param  array<int, int|string>  $itemIds
     * @param  array<int, array{status?: mixed, kembali?: mixed, catatan?: ?string}>  $components  [borrowing_component_id => hasil], lihat LoanComponents::check()
     * @param  array<int, ?string>  $notes  [borrowing_item_id => kondisi yang terlihat saat diterima]
     */
    public function receive(Borrowing $borrowing, User $actor, array $itemIds, array $components = [], array $notes = []): Borrowing
    {
        $this->authorizeProcessing($actor);

        $itemIds = array_values(array_unique(array_map('intval', $itemIds)));

        if ($itemIds === []) {
            throw new WorkflowException('Pilih minimal satu unit yang diterima.');
        }

        $notes = array_filter(array_map(fn (?string $note): string => trim((string) $note), $notes));

        if (array_diff(array_keys($notes), $itemIds) !== []) {
            throw new WorkflowException('Ada catatan untuk unit yang tidak diterima. Centang unitnya, atau hapus catatannya.');
        }

        return DB::transaction(function () use ($borrowing, $actor, $itemIds, $components, $notes): Borrowing {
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
                    'notes' => $notes[$item->id] ?? null,
                ]);
            }

            $items->each(fn (BorrowingItem $item) => $item->setRelation('asset', $assets->get($item->asset_id)));
            $unresolved = $this->components->check($borrowing, $items, $components, $actor);

            $borrowing->refreshStatus();
            $this->sanctions->registerLateReturn($borrowing);

            $this->auditStatus('borrowing.received', $borrowing, $actor, $before, [
                'assets' => $assets->pluck('inventory_number')->values()->all(),
                ...($unresolved === [] ? [] : ['components' => $unresolved]),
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
        array $photos = [],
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

        if ($result === InspectionResult::Passed && $photos !== []) {
            throw new WorkflowException('Foto kerusakan hanya untuk hasil rusak.');
        }

        return DB::transaction(function () use ($item, $actor, $result, $condition, $notes, $photos): BorrowingItem {
            $borrowing = Borrowing::query()->lockForUpdate()->findOrFail($item->borrowing_id);
            $before = $borrowing->status;
            $item = BorrowingItem::query()->lockForUpdate()->findOrFail($item->id);

            if (! in_array($item->item_status, BorrowingItemStatus::awaitingInspection(), true)) {
                throw new WorkflowException('Unit ini tidak sedang menunggu pemeriksaan.');
            }

            $asset = $this->lockAssets([$item->asset_id])->first();
            $this->components->refuseUnresolved($item, $asset);
            $passed = $result === InspectionResult::Passed;
            $inspection = $item->returnInspection()->firstOrFail();

            $inspection->update([
                'inspected_by' => $actor->id,
                'completed_at' => now(),
                'overall_result' => $result,
                'condition_status' => $condition,
                // Catatan saat diterima tidak hilang bila pemeriksaannya tanpa catatan.
                'notes' => $notes ?? $inspection->notes,
            ]);

            $asset->update([
                'condition_status' => $condition,
                'operational_status' => $passed ? OperationalStatus::Ready : OperationalStatus::Maintenance,
            ]);

            $item->update(['item_status' => $passed ? BorrowingItemStatus::Completed : BorrowingItemStatus::FollowUp]);

            if (! $passed) {
                $this->followUps->open($item, $asset, $actor, (string) $notes, $photos);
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

    /**
     * Kelengkapan rusak dilaporkan ke Kaprog: kelengkapannya tertutup, unitnya selesai diperiksa dengan hasil rusak,
     * dan kasusnya langsung diteruskan. Semuanya atau tidak sama sekali.
     *
     * @param  array<int, int|string>  $componentIds  semua kelengkapan rusak dari satu unit
     * @param  array<int, UploadedFile>  $photos
     */
    public function reportDamage(Borrowing $borrowing, User $actor, array $componentIds, ?DamageCause $cause, ?string $notes, ?string $statement = null, array $photos = []): FollowUp
    {
        $this->authorizeProcessing($actor);

        $componentIds = array_values(array_unique(array_map('intval', $componentIds)));

        if ($componentIds === []) {
            throw new WorkflowException('Pilih minimal satu kelengkapan.');
        }

        if ($cause === null) {
            throw new WorkflowException('Dugaan penyebab wajib dipilih.');
        }

        return DB::transaction(function () use ($borrowing, $actor, $componentIds, $cause, $notes, $statement, $photos): FollowUp {
            $borrowing = Borrowing::query()->lockForUpdate()->findOrFail($borrowing->id);
            $items = $borrowing->items()->whereHas('components', fn (Builder $components) => $components->whereKey($componentIds))->lockForUpdate()->get();

            if ($items->count() > 1) {
                throw new WorkflowException('Laporkan satu unit dulu. Penyebab dan catatan tiap unit bisa berbeda.');
            }

            $item = $items->first() ?? throw new WorkflowException('Ada kelengkapan yang sudah diselesaikan. Muat ulang halaman.');
            $components = $this->components->confirmDamage($borrowing, $item, $this->lockAssets([$item->asset_id])->first(), $actor, $componentIds);
            $this->inspect($item, $actor, InspectionResult::Damaged, ConditionStatus::Damaged, $notes, $photos);
            $followUp = $this->followUps->forward(FollowUp::query()->where('borrowing_item_id', $item->id)->sole(), $actor, null, $cause, $statement);
            $this->components->notifySettled($borrowing, $components, $actor);

            return $followUp;
        });
    }

    /**
     * Beberapa unit dari satu transaksi yang semuanya layak dengan kondisi sama. Unit rusak tetap lewat inspect().
     *
     * @param  array<int, int|string>  $itemIds
     */
    public function inspectMany(Borrowing $borrowing, User $actor, array $itemIds, ConditionStatus $condition, ?string $notes = null): int
    {
        $this->authorizeProcessing($actor);

        $itemIds = array_values(array_unique(array_map('intval', $itemIds)));

        if ($itemIds === []) {
            throw new WorkflowException('Pilih minimal satu unit yang diperiksa.');
        }

        return DB::transaction(function () use ($borrowing, $actor, $itemIds, $condition, $notes): int {
            Borrowing::query()->lockForUpdate()->findOrFail($borrowing->id);
            // Urut aset, sama dengan urutan kunci di alur lain.
            $items = $borrowing->items()->whereKey($itemIds)->reorder('asset_id')->get();

            if ($items->count() !== count($itemIds)) {
                throw new WorkflowException('Ada unit yang bukan dari transaksi ini. Muat ulang halaman.');
            }

            $items->each(fn (BorrowingItem $item) => $this->inspect($item, $actor, InspectionResult::Passed, $condition, $notes));

            return $items->count();
        });
    }

    /**
     * @param  array<string, int>  $wanted  [kunci kartu => jumlah]
     * @param  SupportCollection<string, KartuPinjam>  $cards
     */
    private function refuseAboveLimit(User $student, array $wanted, SupportCollection $cards): void
    {
        $held = $this->groups->heldBy($student);

        foreach ($wanted as $key => $quantity) {
            $card = $cards[$key];
            $already = $held[$key]['jumlah'] ?? 0;

            if ($card->batas === null || $already + $quantity <= $card->batas) {
                continue;
            }

            throw new WorkflowException("Maksimal {$card->batas} unit {$card->nama} per siswa. ".($already === 0
                ? "Kamu mengajukan {$quantity} unit."
                : "Kamu sudah mengajukan atau meminjam {$already} unit (".implode(', ', $held[$key]['nomor']).'), jadi '
                    .($already < $card->batas ? 'paling banyak '.($card->batas - $already).' unit lagi.' : 'kembalikan dulu sebelum meminjam lagi.')));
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
