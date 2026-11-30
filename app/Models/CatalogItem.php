<?php

namespace App\Models;

use App\Enums\BorrowingItemStatus;
use App\Enums\TrackingMode;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CatalogItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'category_id', 'manufacturer_id', 'name', 'specification', 'tracking_mode', 'unit',
        'is_borrowable', 'is_consumable', 'is_returnable', 'is_active', 'borrow_cutoff_time',
    ];

    protected $attributes = [
        'tracking_mode' => 'individual',
        'is_borrowable' => true,
        'is_consumable' => false,
        'is_returnable' => true,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'tracking_mode' => TrackingMode::class,
            'is_borrowable' => 'boolean',
            'is_consumable' => 'boolean',
            'is_returnable' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function manufacturer(): BelongsTo
    {
        return $this->belongsTo(Manufacturer::class);
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    public function borrowingItems(): HasMany
    {
        return $this->hasMany(BorrowingItem::class);
    }

    /** Batas jam pinjam dalam WIB, misal "13.00". */
    public function cutoffLabel(): ?string
    {
        return $this->borrow_cutoff_time === null ? null : str_replace(':', '.', substr($this->borrow_cutoff_time, 0, 5));
    }

    /** Tepat di batas masih dianggap sebelum. Dibandingkan sebagai jam WIB. */
    public function isAfterCutoff(CarbonInterface $time): bool
    {
        return $this->borrow_cutoff_time !== null
            && $time->avoidMutation()->setTimezone(config('pikat.display_timezone'))->format('H:i:s') > substr($this->borrow_cutoff_time.':00', 0, 8);
    }

    /** Peringatan untuk siswa yang mengajukan lewat batas jam. */
    public function cutoffWarning(): string
    {
        return "{$this->name} biasanya tidak dipinjamkan setelah {$this->cutoffLabel()} WIB supaya tidak terlambat dikembalikan.";
    }

    /** Foto templat model ini. */
    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class);
    }

    public function coverPhoto(): BelongsTo
    {
        return $this->belongsTo(Photo::class, 'photo_id');
    }

    /** Barang yang boleh tampil di katalog siswa. */
    #[Scope]
    protected function listed(Builder $query): void
    {
        $query->where('is_active', true)
            ->where('is_borrowable', true)
            ->where('tracking_mode', TrackingMode::Individual);
    }

    /** Angka di kartu katalog: tersedia, jumlah unit aktif, dan yang sedang dipinjam. */
    #[Scope]
    protected function withCardCounts(Builder $query): void
    {
        $query->withAvailableCount()->withCount([
            'assets as total_count' => fn (Builder $assets) => $assets->where('assets.is_active', true),
            'borrowingItems as issued_count' => fn (Builder $items) => $items->where('item_status', BorrowingItemStatus::Issued),
        ]);
    }

    /** Menambah kolom available_count sesuai definisi BR-020 dan BR-021. */
    #[Scope]
    protected function withAvailableCount(Builder $query): void
    {
        $query->withCount(['assets as available_count' => fn (Builder $assets) => $assets->allocatable()]);
    }
}
