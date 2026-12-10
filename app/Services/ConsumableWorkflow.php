<?php

namespace App\Services;

use App\Enums\ApprovalDecision;
use App\Enums\BorrowingItemStatus;
use App\Enums\BorrowingStatus;
use App\Enums\BorrowingType;
use App\Enums\RoleName;
use App\Enums\StockMovementType;
use App\Exceptions\WorkflowException;
use App\Models\Borrowing;
use App\Models\CatalogItem;
use App\Models\User;
use App\Notifications\PengajuanBaru;
use App\Notifications\PengajuanDisetujui;
use App\Notifications\PermintaanDiserahkan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Alur Minta barang habis pakai: ajukan, Toolman menentukan jumlah, serah-terima, selesai. Penolakannya memakai
 * BorrowingWorkflow::reject().
 *
 * Urutan kunci: transaksi, item, lalu saldo (urut jenis barang).
 */
class ConsumableWorkflow
{
    public function __construct(
        private AuditLogger $audit,
        private SanctionService $sanctions,
        private StockService $stock,
        private Pemberitahuan $kabar,
    ) {}

    /** @param  array<int, int>  $quantities  [catalog_item_id => jumlah] */
    public function request(User $student, string $purpose, array $quantities): Borrowing
    {
        Gate::forUser($student)->authorize('create', Borrowing::class);

        $purpose = trim($purpose);

        if ($purpose === '') {
            throw new WorkflowException('Tujuan permintaan wajib diisi.');
        }

        if ($quantities === []) {
            throw new WorkflowException('Belum ada barang yang diminta. Pilih minimal satu barang.');
        }

        // Di luar transaksi pengajuan: waktu mulai sanksi harus tersimpan walau pengajuannya ditolak.
        $this->sanctions->refuseIfBlocked($student);

        return DB::transaction(function () use ($student, $purpose, $quantities): Borrowing {
            // Dua klik cepat dari siswa yang sama diproses bergantian.
            User::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();

            $catalog = CatalogItem::query()->requestable()->withStock()->whereKey(array_keys($quantities))->get()->keyBy('id');

            foreach ($quantities as $id => $quantity) {
                $item = $catalog->get($id) ?? throw new WorkflowException('Ada barang yang sudah tidak dapat diminta. Muat ulang katalog.');

                if ($quantity < 1) {
                    throw new WorkflowException("Jumlah {$item->name} minimal 1.");
                }

                $this->refuseAboveLimit($item, $quantity);

                if ($quantity > $item->availableStock()) {
                    throw new WorkflowException($item->availableStock() === 0
                        ? "{$item->name} habis."
                        : "{$item->name} hanya tersedia {$item->stockBalance->label($item->availableStock())}.");
                }
            }

            $borrowing = Borrowing::create([
                'transaction_number' => 'BARU-'.Str::ulid(),
                'type' => BorrowingType::Request,
                'user_id' => $student->id,
                'purpose' => $purpose,
                'requested_at' => now(),
                'status' => BorrowingStatus::PendingApproval,
            ]);

            $date = now(config('pikat.display_timezone'))->format('Ymd');
            $borrowing->update(['transaction_number' => sprintf('PMT-%s-%04d', $date, $borrowing->id)]);

            foreach ($quantities as $id => $quantity) {
                $borrowing->items()->create([
                    'catalog_item_id' => $id,
                    'tracking_mode_snapshot' => $catalog[$id]->tracking_mode,
                    'quantity_requested' => $quantity,
                    'unit_snapshot' => $catalog[$id]->stockBalance->unit,
                    'unit_note_snapshot' => $catalog[$id]->stockBalance->unit_note,
                    'item_status' => BorrowingItemStatus::Requested,
                ]);
            }

            $this->audit->record('request.submitted', $borrowing, $student, null, [
                'transaction_number' => $borrowing->transaction_number,
                'status' => $borrowing->status->value,
                'items' => $quantities,
            ]);

            $this->kabar->kePeran(RoleName::Toolman, new PengajuanBaru($borrowing), $student);

            return $borrowing;
        });
    }

    /**
     * Toolman menentukan jumlah yang diberikan. Nol berarti barang itu tidak diberikan. Stok belum berkurang.
     *
     * @param  array<int, int>  $quantities  [borrowing_item_id => jumlah]
     */
    public function approve(Borrowing $borrowing, User $actor, array $quantities): Borrowing
    {
        Gate::forUser($actor)->authorize('process', Borrowing::class);

        return DB::transaction(function () use ($borrowing, $actor, $quantities): Borrowing {
            $borrowing = $this->lockRequest($borrowing, BorrowingStatus::PendingApproval, 'Permintaan ini sudah diproses.');
            $items = $borrowing->items()->lockForUpdate()->get();
            $catalogIds = $items->pluck('catalog_item_id')->all();
            $balances = $this->stock->lock($catalogIds);
            // Dibaca setelah saldo terkunci, jadi persetujuan lain tidak menyela.
            $reserved = $this->stock->reserved($catalogIds);
            $catalog = CatalogItem::query()->with('stockBalance')->whereKey($catalogIds)->get()->keyBy('id');
            $total = 0;

            foreach ($items as $item) {
                $name = $catalog[$item->catalog_item_id]->name;
                $quantity = $quantities[$item->id] ?? throw new WorkflowException("Isi jumlah {$name} yang diberikan.");

                if ($quantity < 0) {
                    throw new WorkflowException("Jumlah {$name} tidak boleh kurang dari 0.");
                }

                if ($quantity > (int) $item->quantity_requested) {
                    throw new WorkflowException("Jumlah {$name} tidak boleh melebihi yang diminta, {$item->quantityText((int) $item->quantity_requested)}.");
                }

                if ($quantity > 0) {
                    $this->refuseAboveLimit($catalog[$item->catalog_item_id], $quantity);
                }

                $balance = $balances->get($item->catalog_item_id);
                $available = max(0, ($balance?->quantity ?? 0) - ($reserved[$item->catalog_item_id] ?? 0));

                if ($quantity > $available) {
                    throw new WorkflowException("{$name} hanya tersedia {$item->quantityText($available)}.");
                }

                $item->update([
                    'quantity_approved' => $quantity,
                    'item_status' => $quantity === 0 ? BorrowingItemStatus::Rejected : BorrowingItemStatus::Approved,
                ]);
                $total += $quantity;
            }

            if ($total === 0) {
                throw new WorkflowException('Semua jumlah 0. Gunakan Tolak dan tulis alasannya.');
            }

            $borrowing->update(['status' => BorrowingStatus::Approved, 'approved_by' => $actor->id, 'approved_at' => now()]);
            $borrowing->approvals()->create(['reviewer_id' => $actor->id, 'decision' => ApprovalDecision::Approved, 'decided_at' => now()]);

            $this->audit->record('request.approved', $borrowing, $actor,
                ['status' => BorrowingStatus::PendingApproval->value],
                ['status' => $borrowing->status->value, 'items' => $items->pluck('quantity_approved', 'id')->all()],
            );
            $this->kabar->ke($borrowing->user_id, new PengajuanDisetujui($borrowing), $actor);

            return $borrowing;
        });
    }

    /** Serah-terima fisik. Di sinilah stok berkurang, dan permintaannya langsung selesai. */
    public function handover(Borrowing $borrowing, User $actor, ?string $note = null): Borrowing
    {
        Gate::forUser($actor)->authorize('process', Borrowing::class);

        return DB::transaction(function () use ($borrowing, $actor, $note): Borrowing {
            $borrowing = $this->lockRequest($borrowing, BorrowingStatus::Approved, 'Permintaan ini tidak sedang menunggu diambil.');
            $items = $borrowing->items()->where('item_status', BorrowingItemStatus::Approved)->lockForUpdate()->get();
            $balances = $this->stock->lock($items->pluck('catalog_item_id')->all());

            foreach ($items as $item) {
                $balance = $balances->get($item->catalog_item_id) ?? throw new WorkflowException('Stok barang ini belum tercatat.');

                // Saldo bisa turun karena koreksi setelah disetujui. post() menolak bila tidak cukup.
                $this->stock->post($balance, StockMovementType::Handover, -$item->quantity_approved, $actor, [
                    'borrowing_item_id' => $item->id,
                    'note' => filled($note) ? trim($note) : null,
                ]);

                $item->update([
                    'item_status' => BorrowingItemStatus::Completed,
                    'quantity_issued' => $item->quantity_approved,
                    'quantity_consumed' => $item->quantity_approved,
                ]);
            }

            $borrowing->update(['status' => BorrowingStatus::Completed]);

            $this->audit->record('request.handed_over', $borrowing, $actor,
                ['status' => BorrowingStatus::Approved->value],
                ['status' => $borrowing->status->value, 'items' => $items->pluck('quantity_approved', 'id')->all()],
            );
            $this->kabar->ke($borrowing->user_id, new PermintaanDiserahkan($borrowing), $actor);

            return $borrowing;
        });
    }

    private function refuseAboveLimit(CatalogItem $item, int $quantity): void
    {
        if ($item->max_per_request !== null && $quantity > $item->max_per_request) {
            throw new WorkflowException("{$item->name} maksimal {$item->stockBalance?->label($item->max_per_request)} per permintaan.");
        }
    }

    private function lockRequest(Borrowing $borrowing, BorrowingStatus $expected, string $message): Borrowing
    {
        $locked = Borrowing::query()->lockForUpdate()->findOrFail($borrowing->id);

        if ($locked->type !== BorrowingType::Request) {
            throw new WorkflowException('Transaksi ini peminjaman, bukan permintaan barang habis pakai.');
        }

        if ($locked->status !== $expected) {
            throw new WorkflowException("{$message} Status saat ini: {$locked->status->getLabel()}.");
        }

        return $locked;
    }
}
