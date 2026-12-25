<?php

namespace App\Services;

use App\Enums\BorrowingItemStatus;
use App\Enums\StockMovementType;
use App\Exceptions\WorkflowException;
use App\Models\BorrowingItem;
use App\Models\CatalogItem;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Demo\RuangScope;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Satu-satunya tempat yang mengubah saldo. Setiap perubahan mencatat satu pergerakan dalam transaksi yang sama. */
class StockService
{
    public const MAX = 1_000_000;

    public function __construct(private AuditLogger $audit) {}

    public function add(StockBalance $balance, User $actor, int $quantity, ?string $note = null): StockMovement
    {
        Gate::forUser($actor)->authorize('manage', $balance);

        if ($quantity < 1 || $quantity > self::MAX) {
            throw new WorkflowException('Jumlah tambahan harus bilangan bulat mulai dari 1.');
        }

        return DB::transaction(function () use ($balance, $actor, $quantity, $note): StockMovement {
            $locked = $this->lock([$balance->catalog_item_id])->firstOrFail();

            return $this->recorded('stock.added', $locked, $actor,
                fn () => $this->post($locked, StockMovementType::Add, $quantity, $actor, ['note' => $this->text($note)]));
        });
    }

    /** Tambah stok per kemasan. Yang dicatat tetap satuan kecilnya, hitungannya di catatan, misal "2 x 305 meter". */
    public function addPackages(StockBalance $balance, User $actor, int $packages, int $contents, ?string $note = null): StockMovement
    {
        $this->refuseOutside($packages, 'Jumlah kemasan');
        $this->refuseOutside($contents, 'Isi per kemasan');

        return $this->add($balance, $actor, $packages * $contents, implode('. ', array_filter([
            "{$packages} x {$contents} {$balance->unit}", $this->text($note),
        ])));
    }

    /**
     * Memindahkan seluruh saldo ke jenis lain dengan satuan yang lebih kecil, lalu mengarsipkan jenis asal.
     * Riwayat lama tidak diubah (BR-071).
     *
     * @param  int  $contents  isi satu satuan lama, dalam satuan tujuan
     * @param  int  $expected  saldo asal yang dilihat petugas. Bila sudah berubah, penggabungannya ditolak.
     * @return StockBalance saldo tujuan setelah digabung
     */
    public function merge(StockBalance $from, int $targetItemId, int $contents, int $expected, User $actor): StockBalance
    {
        Gate::forUser($actor)->authorize('manage', $from);

        if ($from->catalog_item_id === $targetItemId) {
            throw new WorkflowException('Jenis tujuan harus berbeda dengan jenis asal.');
        }

        $this->refuseOutside($contents, 'Isi per satuan');

        return DB::transaction(function () use ($from, $targetItemId, $contents, $expected, $actor): StockBalance {
            $ids = [$from->catalog_item_id, $targetItemId];
            $balances = $this->lock($ids);
            // Permintaan yang sedang disimpan memegang baris jenisnya, jadi kunci ini menunggunya sebelum diperiksa.
            $items = CatalogItem::query()->with('manufacturer')->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            [$source, $target] = [$balances->get($from->catalog_item_id), $balances->get($targetItemId)];
            [$sourceItem, $targetItem] = [$items->get($from->catalog_item_id), $items->get($targetItemId)];

            if ($source === null || $target === null || ! $targetItem->is_consumable || ! $targetItem->is_active) {
                throw new WorkflowException('Jenis tujuan harus bahan habis pakai yang masih aktif.');
            }

            if ($source->quantity !== $expected) {
                throw new WorkflowException("Saldo baru saja berubah menjadi {$source->label()}. Buka lagi, lalu periksa hitungannya.");
            }

            if (! $sourceItem->is_active && $source->quantity === 0) {
                throw new WorkflowException("{$sourceItem->fullName()} sudah diarsipkan dan saldonya 0.");
            }

            $this->refuseUnfinished($sourceItem);

            $moved = $source->quantity;
            $before = ['from' => $moved, 'to' => $target->quantity];
            $note = "Gabung {$sourceItem->fullName()} ke {$targetItem->fullName()}: {$moved} {$source->unit} x {$contents} {$target->unit} = ".($moved * $contents)." {$target->unit}";

            // Koreksi bernilai 0 ditolak buku pergerakan.
            if ($moved > 0) {
                $this->post($source, StockMovementType::Correction, -$moved, $actor, ['note' => $note]);
                $this->post($target, StockMovementType::Add, $moved * $contents, $actor, ['note' => $note]);
            }

            $sourceItem->update(['is_active' => false]);
            $this->audit->record('stock.merged', $source, $actor, $before, [
                'from' => $source->quantity, 'to' => $target->quantity, 'target_catalog_item_id' => $targetItemId, 'contents' => $contents, 'note' => $note,
            ]);

            return $target;
        });
    }

    /**
     * Menyesuaikan saldo dengan hasil hitung fisik.
     *
     * @param  int  $expected  saldo yang dilihat petugas. Bila sudah berubah, hitungannya tidak berlaku lagi.
     */
    public function correct(StockBalance $balance, User $actor, int $expected, int $actual, ?string $note): StockMovement
    {
        Gate::forUser($actor)->authorize('manage', $balance);

        $note = $this->text($note) ?? throw new WorkflowException('Catatan koreksi wajib diisi.');

        if ($actual < 0 || $actual > self::MAX) {
            throw new WorkflowException('Jumlah sebenarnya harus bilangan bulat mulai dari 0.');
        }

        return DB::transaction(function () use ($balance, $actor, $expected, $actual, $note): StockMovement {
            $locked = $this->lock([$balance->catalog_item_id])->firstOrFail();

            if ($locked->quantity !== $expected) {
                throw new WorkflowException("Saldo baru saja berubah menjadi {$locked->label()}. Hitung ulang, lalu coba lagi.");
            }

            if ($actual === $expected) {
                throw new WorkflowException('Jumlahnya sama dengan saldo, tidak ada yang dikoreksi.');
            }

            return $this->recorded('stock.corrected', $locked, $actor,
                fn () => $this->post($locked, StockMovementType::Correction, $actual - $expected, $actor, ['note' => $note]));
        });
    }

    /**
     * Mengunci saldo, selalu urut jenis barang supaya tidak saling mengunci. Panggil di dalam transaksi.
     *
     * @param  array<int, int>  $catalogItemIds
     * @return Collection<int, StockBalance> berkunci catalog_item_id
     */
    public function lock(array $catalogItemIds): Collection
    {
        return StockBalance::query()->whereIn('catalog_item_id', $catalogItemIds)
            ->orderBy('catalog_item_id')->lockForUpdate()->get()->keyBy('catalog_item_id');
    }

    /**
     * Jumlah yang sudah disetujui tetapi belum diserahkan.
     *
     * @param  array<int, int>  $catalogItemIds
     * @return array<int, int> [catalog_item_id => jumlah]
     */
    public function reserved(array $catalogItemIds): array
    {
        // Stok dipakai bersama semua ruang demo (P35).
        return BorrowingItem::query()->withoutGlobalScope(RuangScope::class)->toBase()
            ->whereIn('catalog_item_id', $catalogItemIds)
            ->where('borrowing_type', BorrowingItem::TYPE_REQUEST)
            ->where('item_status', BorrowingItemStatus::Approved->value)
            ->groupBy('catalog_item_id')
            ->selectRaw('catalog_item_id, SUM(quantity_approved) AS jumlah')
            ->pluck('jumlah', 'catalog_item_id')
            ->map(fn ($jumlah): int => (int) $jumlah)->all();
    }

    /**
     * Mengubah saldo yang SUDAH dikunci dan mencatat pergerakannya.
     *
     * @param  array<string, mixed>  $extra
     */
    public function post(StockBalance $locked, StockMovementType $type, int $quantity, ?User $actor, array $extra = []): StockMovement
    {
        $after = $locked->quantity + $quantity;

        if ($after < 0) {
            throw new WorkflowException("Stok {$locked->catalogItem()->value('name')} tidak cukup, sisa {$locked->label()}.");
        }

        if ($after > self::MAX) {
            throw new WorkflowException('Saldo melebihi batas yang bisa dicatat.');
        }

        $locked->forceFill(['quantity' => $after])->save();

        return StockMovement::create([
            ...$extra,
            'catalog_item_id' => $locked->catalog_item_id,
            'type' => $type,
            'quantity' => $quantity,
            'created_by' => $actor?->id,
        ]);
    }

    /** @param  callable(): StockMovement  $post */
    private function recorded(string $action, StockBalance $locked, User $actor, callable $post): StockMovement
    {
        $before = $locked->quantity;
        $movement = $post();
        $this->audit->record($action, $locked, $actor, ['quantity' => $before], ['quantity' => $locked->quantity, 'note' => $movement->note]);

        return $movement;
    }

    /** Permintaan yang masih menunggu atau belum diserahkan, dari semua ruang demo. */
    private function refuseUnfinished(CatalogItem $item): void
    {
        $unfinished = BorrowingItem::query()->withoutGlobalScope(RuangScope::class)
            ->where('catalog_item_id', $item->id)
            ->where('borrowing_type', BorrowingItem::TYPE_REQUEST)
            ->whereIn('item_status', [BorrowingItemStatus::Requested, BorrowingItemStatus::Approved])
            ->count();

        if ($unfinished > 0) {
            throw new WorkflowException("{$item->fullName()} masih punya {$unfinished} permintaan yang belum selesai. Selesaikan dulu, lalu gabungkan.");
        }
    }

    private function refuseOutside(int $value, string $label): void
    {
        if ($value < 1 || $value > self::MAX) {
            throw new WorkflowException("{$label} harus bilangan bulat mulai dari 1.");
        }
    }

    private function text(?string $note): ?string
    {
        $note = trim((string) $note);

        return $note === '' ? null : $note;
    }
}
