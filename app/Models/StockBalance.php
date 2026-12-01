<?php

namespace App\Models;

use App\Support\Satuan;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Saldo satu jenis barang habis pakai. Jumlahnya hanya diubah StockService, bersama pergerakannya. */
class StockBalance extends Model
{
    protected $fillable = ['catalog_item_id', 'location_id', 'unit', 'unit_note'];

    protected $attributes = ['quantity' => 0];

    protected function casts(): array
    {
        return ['quantity' => 'integer'];
    }

    public function catalogItem(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** Terbaru lebih dulu. */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'catalog_item_id', 'catalog_item_id')->orderByDesc('id');
    }

    /** Jumlah dengan satuan dan kemasan. Tanpa angka berarti saldo. */
    public function label(?int $quantity = null): string
    {
        return Satuan::teks($quantity ?? $this->quantity, $this->unit, $this->unit_note);
    }

    /** Jenis aktif yang ambangnya diisi dan saldonya sudah di ambang atau di bawahnya. */
    #[Scope]
    protected function low(Builder $query): void
    {
        $query->whereHas('catalogItem', fn (Builder $item) => $item->where('is_active', true)
            ->whereNotNull('low_stock_threshold')
            ->whereColumn('stock_balances.quantity', '<=', 'catalog_items.low_stock_threshold'));
    }
}
