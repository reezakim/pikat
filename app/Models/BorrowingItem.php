<?php

namespace App\Models;

use App\Enums\BorrowingItemStatus;
use App\Enums\InspectionType;
use App\Enums\TrackingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class BorrowingItem extends Model
{
    public const TYPE_LOAN = 'loan';

    protected $fillable = [
        'borrowing_id', 'catalog_item_id', 'tracking_mode_snapshot', 'asset_id', 'quantity_requested',
        'quantity_issued', 'quantity_returned', 'quantity_consumed', 'unit_snapshot', 'item_status', 'after_cutoff',
    ];

    protected $attributes = ['borrowing_type' => self::TYPE_LOAN, 'after_cutoff' => false];

    /** borrower_id selalu disalin dari transaksinya, tidak pernah dari masukan. */
    protected static function booted(): void
    {
        static::creating(function (BorrowingItem $item): void {
            $item->borrower_id = Borrowing::query()->whereKey($item->borrowing_id)->value('user_id');
        });
    }

    protected function casts(): array
    {
        return [
            'tracking_mode_snapshot' => TrackingMode::class,
            'item_status' => BorrowingItemStatus::class,
            'after_cutoff' => 'boolean',
        ];
    }

    public function borrowing(): BelongsTo
    {
        return $this->belongsTo(Borrowing::class);
    }

    public function catalogItem(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(Inspection::class);
    }

    public function checkoutInspection(): HasOne
    {
        return $this->hasOne(Inspection::class)->where('inspection_type', InspectionType::Checkout);
    }

    public function returnInspection(): HasOne
    {
        return $this->hasOne(Inspection::class)->where('inspection_type', InspectionType::Return);
    }

    public function followUp(): HasOne
    {
        return $this->hasOne(FollowUp::class);
    }

    /** Lencana "Setelah 13.00", atau null bila diajukan sebelum batas jam. */
    public function cutoffLabel(): ?string
    {
        return $this->after_cutoff ? 'Setelah '.($this->catalogItem->cutoffLabel() ?? 'batas jam') : null;
    }

    /** Nama barang dengan nomor unit bila sudah dialokasikan. */
    public function unitLabel(): string
    {
        return $this->catalogItem->name.($this->asset ? " ({$this->asset->inventory_number})" : '');
    }
}
