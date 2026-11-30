<?php

namespace App\Models;

use App\Enums\BorrowingItemStatus;
use App\Enums\ConditionStatus;
use App\Enums\OperationalStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Asset extends Model
{
    use HasFactory;

    protected $fillable = [
        'catalog_item_id', 'location_id', 'inventory_number', 'serial_number', 'condition_status',
        'operational_status', 'notes', 'acquired_at', 'acquired_period', 'source_reference', 'is_active',
    ];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return [
            'condition_status' => ConditionStatus::class,
            'operational_status' => OperationalStatus::class,
            'acquired_at' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function catalogItem(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** Foto aset sendiri. Tidak fillable: hanya PhotoManager dan AssetRegistry yang mengubahnya. */
    public function photo(): BelongsTo
    {
        return $this->belongsTo(Photo::class);
    }

    /** Urutan tampil: foto aset, sampul model, lalu null (ikon bawaan). */
    public function displayPhoto(): ?Photo
    {
        return $this->photo ?? $this->catalogItem->coverPhoto;
    }

    public function borrowingItems(): HasMany
    {
        return $this->hasMany(BorrowingItem::class);
    }

    /** Kasus kerusakan, terbaru lebih dulu. */
    public function followUps(): HasMany
    {
        return $this->hasMany(FollowUp::class)->orderByDesc('id');
    }

    public function activeAllocations(): HasMany
    {
        return $this->borrowingItems()->whereIn('item_status', BorrowingItemStatus::activeAllocations());
    }

    /** Unit yang dapat dialokasikan menurut BR-020 dan BR-021. */
    #[Scope]
    protected function allocatable(Builder $query): void
    {
        $query->where('assets.is_active', true)
            ->where('operational_status', OperationalStatus::Ready)
            ->whereIn('condition_status', [ConditionStatus::Good, ConditionStatus::Fair])
            ->whereDoesntHave('activeAllocations');
    }

    public function hasActiveAllocation(): bool
    {
        return $this->relationLoaded('activeAllocations')
            ? $this->activeAllocations->isNotEmpty()
            : $this->activeAllocations()->exists();
    }

    /** Alasan unit tidak bisa dialokasikan, atau null bila layak. */
    public function allocationBlockReason(): ?string
    {
        return $this->eligibilityBlockReason()
            ?? ($this->hasActiveAllocation() ? 'Unit ini baru saja dialokasikan ke pengajuan lain. Pilih unit lain.' : null);
    }

    /** Kelayakan fisik dan operasional saja, tanpa melihat alokasi. */
    public function eligibilityBlockReason(): ?string
    {
        if (! $this->is_active) {
            return 'Unit ini sudah diarsipkan.';
        }

        if ($this->operational_status === OperationalStatus::PermanentPlacement) {
            return "Unit ini terpasang tetap di {$this->location->name}.";
        }

        if (! $this->condition_status->isBorrowable()) {
            return $this->condition_status === ConditionStatus::Damaged
                ? 'Unit ini tidak bisa dipinjam: kondisinya rusak berat.'
                : 'Unit ini tidak bisa dipinjam: kondisinya belum diperiksa.';
        }

        if ($this->operational_status !== OperationalStatus::Ready) {
            return 'Unit ini tidak bisa dipinjam: '.mb_strtolower($this->operational_status->getLabel()).'.';
        }

        return null;
    }
}
