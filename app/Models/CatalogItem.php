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
use Illuminate\Database\Eloquent\Relations\HasOne;

class CatalogItem extends Model
{
    use HasFactory;

    public const MAX_PER_REQUEST = 30000;

    protected $fillable = [
        'category_id', 'manufacturer_id', 'name', 'specification', 'tracking_mode', 'unit',
        'is_borrowable', 'is_consumable', 'is_returnable', 'is_active', 'borrow_cutoff_time',
        'max_per_request', 'low_stock_threshold',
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
            'max_per_request' => 'integer',
            'low_stock_threshold' => 'integer',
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

    /** Hanya untuk barang habis pakai. */
    public function stockBalance(): HasOne
    {
        return $this->hasOne(StockBalance::class);
    }

    /** Saldo dikurangi yang sudah disetujui tetapi belum diserahkan. Muat dengan withStock(). */
    public function availableStock(): int
    {
        return max(0, ($this->stockBalance?->quantity ?? 0) - (int) $this->reserved_quantity);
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

    /** Barang di tab Pinjam. */
    #[Scope]
    protected function listed(Builder $query): void
    {
        $query->where('is_active', true)
            ->where('is_borrowable', true)
            ->where('is_consumable', false)
            ->where('tracking_mode', TrackingMode::Individual)
            // Jenis yang semua unitnya tersembunyi ikut tersembunyi. Jenis yang belum punya unit tetap tampil.
            ->where(fn (Builder $query) => $query
                ->whereDoesntHave('assets', fn (Builder $assets) => $assets->where('assets.is_active', true))
                ->orWhereHas('assets', fn (Builder $assets) => $assets->shownToStudents()));
    }

    /** Barang di tab Minta. */
    #[Scope]
    protected function requestable(Builder $query): void
    {
        $query->where('is_active', true)
            ->where('is_borrowable', true)
            ->where('is_consumable', true)
            ->where('tracking_mode', TrackingMode::Quantity)
            ->whereHas('stockBalance');
    }

    /** Jenis yang sama: nama, merek, dan spesifikasi persis sama. */
    #[Scope]
    protected function sameKind(Builder $query, string $name, ?int $manufacturerId, ?string $specification): void
    {
        $query->where('name', $name)
            ->where('manufacturer_id', $manufacturerId)
            ->whereRaw("COALESCE(specification, '') = ?", [(string) $specification]);
    }

    /** Memuat saldo dan jumlah yang sudah disetujui tetapi belum diserahkan. */
    #[Scope]
    protected function withStock(Builder $query): void
    {
        $query->with('stockBalance')->withSum(['borrowingItems as reserved_quantity' => fn (Builder $items) => $items
            ->where('borrowing_type', BorrowingItem::TYPE_REQUEST)
            ->where('item_status', BorrowingItemStatus::Approved)], 'quantity_approved');
    }

    /** Angka di kartu katalog: tersedia, jumlah unit aktif, dan yang sedang dipinjam. */
    #[Scope]
    protected function withCardCounts(Builder $query): void
    {
        $query->withAvailableCount()->withCount([
            'assets as total_count' => fn (Builder $assets) => $assets->shownToStudents(),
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
