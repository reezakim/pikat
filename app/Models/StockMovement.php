<?php

namespace App\Models;

use App\Enums\StockMovementType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Buku pergerakan stok. Hanya bertambah (BR-071). */
class StockMovement extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['catalog_item_id', 'type', 'quantity', 'borrowing_item_id', 'created_by', 'note', 'source_reference', 'acquired_period'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Pergerakan stok tidak boleh diubah.'));
        static::deleting(fn () => throw new LogicException('Pergerakan stok tidak boleh dihapus.'));
    }

    protected function casts(): array
    {
        return ['type' => StockMovementType::class, 'quantity' => 'integer', 'created_at' => 'datetime'];
    }

    public function catalogItem(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class);
    }

    public function borrowingItem(): BelongsTo
    {
        return $this->belongsTo(BorrowingItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
