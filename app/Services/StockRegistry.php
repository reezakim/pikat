<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Enums\TrackingMode;
use App\Exceptions\WorkflowException;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\StockBalance;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Jenis bahan habis pakai: pembuatan dan perubahan informasinya. Saldo hanya diubah StockService. */
class StockRegistry
{
    private const ITEM_FIELDS = ['name', 'manufacturer_id', 'specification', 'category_id', 'unit', 'low_stock_threshold', 'max_per_request'];

    private const BALANCE_FIELDS = ['unit', 'unit_note'];

    public function __construct(private StockService $stock, private AuditLogger $audit) {}

    /**
     * Jenis katalog, saldo, dan stok awal dibuat bersama atau tidak sama sekali.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): StockBalance
    {
        Gate::forUser($actor)->authorize('manage', StockBalance::class);

        $clean = $this->validated($data);
        $initial = $this->integer($data['initial'] ?? null, 'Stok awal', 0)
            ?? throw new WorkflowException('Stok awal wajib diisi, boleh 0.');

        return DB::transaction(function () use ($clean, $initial, $actor): StockBalance {
            $this->refuseDuplicate($clean);

            $item = CatalogItem::create([
                ...Arr::only($clean, self::ITEM_FIELDS),
                'tracking_mode' => TrackingMode::Quantity,
                'is_consumable' => true,
                'is_returnable' => false,
            ]);
            StockBalance::create(['catalog_item_id' => $item->id, ...Arr::only($clean, self::BALANCE_FIELDS)]);

            $balance = $this->stock->lock([$item->id])->firstOrFail();
            $this->stock->post($balance, StockMovementType::Initial, $initial, $actor);
            $this->audit->record('stock.item_created', $balance, $actor, null, [...$clean, 'quantity' => $initial]);

            return $balance;
        });
    }

    /**
     * Hanya informasi jenis dan status aktif. Kunci lain, termasuk saldo, diabaikan.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(StockBalance $balance, array $data, User $actor): StockBalance
    {
        Gate::forUser($actor)->authorize('manage', $balance);

        $clean = $this->validated($data, $balance->catalog_item_id);

        return DB::transaction(function () use ($balance, $clean, $data, $actor): StockBalance {
            $item = CatalogItem::query()->lockForUpdate()->findOrFail($balance->catalog_item_id);
            $locked = $this->stock->lock([$item->id])->firstOrFail();
            $this->refuseDuplicate($clean, $item->id);

            $item->fill([...Arr::only($clean, self::ITEM_FIELDS), 'is_active' => (bool) ($data['is_active'] ?? $item->is_active)]);
            $locked->fill(Arr::only($clean, self::BALANCE_FIELDS));

            $after = [...$item->getDirty(), ...$locked->getDirty()];
            $before = array_intersect_key([...$item->getRawOriginal(), ...$locked->getRawOriginal()], $after);
            $item->save();
            $locked->save();

            if ($after !== []) {
                $this->audit->record('stock.item_updated', $locked, $actor, $before, $after);
            }

            return $locked;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validated(array $data, ?int $itemId = null): array
    {
        $name = $this->text($data['name'] ?? null, 'Nama', 255) ?? throw new WorkflowException('Nama wajib diisi.');
        $unit = $this->text($data['unit'] ?? null, 'Satuan', 255) ?? throw new WorkflowException('Satuan wajib diisi.');
        $note = (string) ($data['unit_note'] ?? '');

        if (mb_strlen($note) > 255) {
            throw new WorkflowException('Keterangan kemasan maksimal 255 karakter.');
        }

        // Kategori arsip hanya boleh bila memang sudah dipakai jenis ini.
        $category = Category::query()->whereKey((int) ($data['category_id'] ?? 0))->first();
        $current = $itemId === null ? null : CatalogItem::query()->whereKey($itemId)->value('category_id');

        if ($category === null || (! $category->is_active && $category->id !== $current)) {
            throw new WorkflowException('Pilih kategori yang masih aktif.');
        }

        $manufacturer = filled($data['manufacturer_id'] ?? null) ? (int) $data['manufacturer_id'] : null;

        if ($manufacturer !== null && Manufacturer::query()->whereKey($manufacturer)->doesntExist()) {
            throw new WorkflowException('Merek tidak ditemukan.');
        }

        return [
            'name' => $name,
            'manufacturer_id' => $manufacturer,
            'specification' => $this->text($data['specification'] ?? null, 'Spesifikasi', 1000),
            'category_id' => $category->id,
            'unit' => $unit,
            // Apa adanya, tanpa dirapikan atau dikonversi.
            'unit_note' => trim($note) === '' ? null : $note,
            'low_stock_threshold' => $this->integer($data['low_stock_threshold'] ?? null, 'Ambang stok menipis', 0),
            'max_per_request' => $this->integer($data['max_per_request'] ?? null, 'Maksimal per permintaan', 1, CatalogItem::MAX_PER_REQUEST),
        ];
    }

    private function text(mixed $value, string $label, int $max): ?string
    {
        $value = trim((string) $value);

        if (mb_strlen($value) > $max) {
            throw new WorkflowException("{$label} maksimal {$max} karakter.");
        }

        return $value === '' ? null : $value;
    }

    /** Menolak pecahan, bukan membulatkannya. */
    private function integer(mixed $value, string $label, int $min, int $max = StockService::MAX): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);

        return $number === false
            ? throw new WorkflowException("{$label} harus bilangan bulat dari {$min} sampai {$max}.")
            : $number;
    }

    /** @param  array<string, mixed>  $clean */
    private function refuseDuplicate(array $clean, ?int $exceptId = null): void
    {
        $exists = CatalogItem::query()
            ->sameKind($clean['name'], $clean['manufacturer_id'], $clean['specification'])
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();

        if ($exists) {
            throw new WorkflowException('Jenis dengan nama, merek, dan spesifikasi ini sudah ada di Katalog.');
        }
    }
}
