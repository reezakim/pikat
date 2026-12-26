<?php

namespace App\Models;

use App\Enums\ComponentStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Salinan kelengkapan satu unit saat diserahkan (BR-042). Mengubah Katalog tidak mengubahnya.
 *
 * returned_quantity: yang kembali dalam keadaan baik. issued_quantity 0 berarti tidak ikut diserahkan.
 */
class BorrowingComponent extends Model
{
    protected $fillable = [
        'borrowing_item_id', 'component_name_snapshot', 'required_quantity', 'issued_quantity', 'returned_quantity',
        'verification_status', 'notes', 'resolved_by', 'resolved_at', 'replaced_at',
    ];

    protected function casts(): array
    {
        return [
            'required_quantity' => 'integer',
            'issued_quantity' => 'integer',
            'returned_quantity' => 'integer',
            'verification_status' => ComponentStatus::class,
            'resolved_at' => 'datetime',
            'replaced_at' => 'datetime',
        ];
    }

    public function borrowingItem(): BelongsTo
    {
        return $this->belongsTo(BorrowingItem::class);
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function isUnresolved(): bool
    {
        return in_array($this->verification_status, ComponentStatus::unresolved(), true);
    }

    /** Yang belum ada di Toolman dalam keadaan baik. */
    public function missingQuantity(): int
    {
        return $this->issued_quantity - $this->returned_quantity;
    }

    /** "1 Adaptor" */
    public function label(): string
    {
        return "{$this->issued_quantity} {$this->component_name_snapshot}";
    }

    /** "Adaptor belum kembali", "Kabel power belum kembali (1 dari 2)", atau "Adaptor rusak". */
    public function problem(): string
    {
        return $this->component_name_snapshot
            .($this->verification_status === ComponentStatus::Damaged ? ' rusak' : ' belum kembali')
            .($this->issued_quantity > 1 ? ' ('.$this->missingQuantity()." dari {$this->issued_quantity})" : '');
    }

    /** "1 Adaptor", lalu hasilnya setelah dicek. */
    public function detail(): string
    {
        if ($this->issued_quantity === 0) {
            return "{$this->component_name_snapshot} tidak ikut diserahkan";
        }

        if ($this->verification_status === ComponentStatus::Pending) {
            return $this->label();
        }

        $partial = $this->returned_quantity > 0 && $this->returned_quantity < $this->issued_quantity ? "kembali {$this->returned_quantity}, " : '';

        return "{$this->label()} ({$partial}".lcfirst($this->verification_status->getLabel()).')';
    }

    #[Scope]
    protected function unresolved(Builder $query): void
    {
        $query->whereIn('verification_status', ComponentStatus::unresolved());
    }
}
