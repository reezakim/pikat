<?php

namespace App\Models;

use App\Enums\BorrowingItemStatus;
use App\Enums\OperationalStatus;
use App\Enums\TrackingMode;
use App\Exceptions\WorkflowException;
use App\Support\CsvBerkas;
use App\Support\Demo\RuangScope;
use App\Support\Kunci;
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

    /** Pengisi nama turunan bila datanya kosong. */
    public const TANPA_MODEL = 'Tanpa model';

    public const TANPA_PABRIKAN = 'Tanpa pabrikan';

    protected $fillable = [
        'category_id', 'type_id', 'manufacturer_id', 'model', 'name', 'specification', 'tracking_mode', 'unit',
        'is_borrowable', 'is_consumable', 'is_returnable', 'is_active', 'borrow_cutoff_time',
        'max_per_request', 'low_stock_threshold', 'kelompok_siswa', 'kelengkapan',
    ];

    protected $attributes = [
        'tracking_mode' => 'individual',
        // "Boleh untuk siswa". Tertutup sampai dibuka lewat Katalog atau pikat:izin-siswa.
        'is_borrowable' => false,
        'is_consumable' => false,
        'is_returnable' => true,
        'is_active' => true,
    ];

    /** Kolom yang menentukan nama turunan, identitas, dan kategori jenis bertipe. */
    private const KIND_FIELDS = ['type_id', 'manufacturer_id', 'model', 'specification', 'name', 'category_id'];

    protected static function booted(): void
    {
        static::saving(function (CatalogItem $item): void {
            $item->kelompok_siswa = CsvBerkas::rapikan((string) $item->kelompok_siswa) ?: null;

            if ($item->isDirty(self::KIND_FIELDS)) {
                $item->derive();
            }
        });
    }

    public static function derivedName(string $type, ?string $model, ?string $manufacturer): string
    {
        return implode(' - ', [
            $type,
            filled($model) ? $model : self::TANPA_MODEL,
            filled($manufacturer) ? $manufacturer : self::TANPA_PABRIKAN,
        ]);
    }

    /** Sama untuk penulisan yang hanya berbeda huruf besar/kecil atau spasi. */
    public static function identityKey(int $typeId, ?int $manufacturerId, ?string $model, ?string $specification): string
    {
        return hash('sha256', json_encode([$typeId, $manufacturerId, Kunci::dari($model), Kunci::dari($specification)], JSON_THROW_ON_ERROR));
    }

    /**
     * Dipanggil setelah nama tipe atau pabrikan berubah.
     *
     * @param  Builder<CatalogItem>  $query
     */
    public static function refreshDerived(Builder $query): void
    {
        $query->whereNotNull('type_id')->get()->each(function (CatalogItem $item): void {
            $item->derive();
            $item->save();
        });
    }

    /** Jenis tanpa tipe (data lama dan barang habis pakai) tetap memakai namanya sendiri. */
    private function derive(): void
    {
        $this->model = CsvBerkas::rapikan((string) $this->model) ?: null;

        if ($this->type_id === null) {
            $this->identity_key = null;

            return;
        }

        $type = AssetType::query()->findOrFail($this->type_id);
        $this->category_id = $type->category_id;
        $this->name = self::derivedName(
            $type->name,
            $this->model,
            $this->manufacturer_id === null ? null : Manufacturer::query()->findOrFail($this->manufacturer_id)->name,
        );
        $this->identity_key = self::identityKey($type->id, $this->manufacturer_id, $this->model, $this->specification);

        $twin = self::query()->where('identity_key', $this->identity_key)->when($this->exists, fn ($query) => $query->whereKeyNot($this->getKey()));

        if ($twin->exists()) {
            throw new WorkflowException('Jenis dengan tipe, pabrikan, model, dan spesifikasi ini sudah ada di Katalog.');
        }
    }

    /** Kunci kartu di katalog peminjam: kelompoknya, atau jenis itu sendiri bila tanpa kelompok. */
    public static function groupKey(?string $group, int $id): string
    {
        return blank($group) ? "jenis:{$id}" : 'kelompok:'.Kunci::dari($group);
    }

    /** Tipe teknis tanpa pabrikan dan tanpa model tidak bisa dikenali, jadi unitnya diperiksa Toolman dulu. */
    public function requiresVerification(): bool
    {
        return $this->type_id !== null && $this->type->is_technical && $this->manufacturer_id === null && blank($this->model);
    }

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
            // Lihat App\Support\Kelengkapan. null = belum diisi, [] = tanpa kelengkapan.
            'kelengkapan' => 'array',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(AssetType::class, 'type_id');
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

    /** Nama dengan pembedanya. Nama jenis bertipe sudah memuat model dan pabrikan. */
    public function fullName(): string
    {
        $details = array_filter([$this->type_id === null ? $this->manufacturer?->name : null, $this->specification], filled(...));

        return $this->name.($details === [] ? '' : ' ('.implode(', ', $details).')');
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

    /** Peringatan untuk peminjam yang mengajukan lewat batas jam. */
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

    /** Jenis pinjaman yang aktif, dibuka untuk siswa atau tidak. */
    #[Scope]
    protected function loanKind(Builder $query): void
    {
        $query->where('is_active', true)
            ->where('is_consumable', false)
            ->where('tracking_mode', TrackingMode::Individual);
    }

    /**
     * Jenis yang boleh diajukan orang ini, termasuk yang semua unitnya belum diverifikasi. Siswa hanya jenis yang dibuka
     * (is_borrowable). Guru dan Kaprog semua jenis.
     */
    #[Scope]
    protected function openForLoan(Builder $query, User $peminjam): void
    {
        $query->loanKind()->unless($peminjam->pinjamSepertiGuru(), fn (Builder $query) => $query->where('is_borrowable', true));
    }

    /** Jenis pinjaman yang kelengkapannya belum diisi dan belum dinyatakan tanpa kelengkapan. */
    #[Scope]
    protected function withoutKelengkapan(Builder $query): void
    {
        $query->whereNull('kelengkapan')->where('is_consumable', false);
    }

    /** Barang di tab Pinjam untuk orang ini. */
    #[Scope]
    protected function listed(Builder $query, User $peminjam): void
    {
        $query->openForLoan($peminjam);

        // Semua jenis terbuka untuk Guru dan Kaprog, jadi yang tanpa unit atau yang semua unitnya tidak dapat dipakai
        // disembunyikan supaya katalognya tidak penuh kartu kosong.
        if ($peminjam->pinjamSepertiGuru()) {
            $query->whereHas('assets', fn (Builder $assets) => $assets->shownTo($peminjam)->where('operational_status', '!=', OperationalStatus::Unusable));

            return;
        }

        // Jenis yang semua unitnya tersembunyi ikut tersembunyi. Jenis yang belum punya unit tetap tampil.
        $query->where(fn (Builder $query) => $query
            ->whereDoesntHave('assets', fn (Builder $assets) => $assets->where('assets.is_active', true))
            ->orWhereHas('assets', fn (Builder $assets) => $assets->shownTo($peminjam)));
    }

    /** Barang di tab Minta, sama untuk semua peminjam. */
    #[Scope]
    protected function requestable(Builder $query): void
    {
        $query->where('is_active', true)
            ->where('is_borrowable', true)
            ->where('is_consumable', true)
            ->where('tracking_mode', TrackingMode::Quantity)
            ->whereHas('stockBalance');
    }

    /** Pencarian: nama (memuat tipe, model, dan pabrikan bila bertipe), model, spesifikasi, kelompok, atau pabrikan. */
    #[Scope]
    protected function matching(Builder $query, string $search): void
    {
        $like = '%'.addcslashes($search, '%_\\').'%';

        $query->where(fn (Builder $query) => $query
            ->where('catalog_items.name', 'ilike', $like)
            ->orWhere('catalog_items.model', 'ilike', $like)
            ->orWhere('catalog_items.specification', 'ilike', $like)
            ->orWhere('catalog_items.kelompok_siswa', 'ilike', $like)
            ->orWhereHas('manufacturer', fn (Builder $manufacturer) => $manufacturer->where('manufacturers.name', 'ilike', $like)));
    }

    /** Jenis yang sama: nama, merek, dan spesifikasi persis sama. */
    #[Scope]
    protected function sameKind(Builder $query, string $name, ?int $manufacturerId, ?string $specification): void
    {
        $query->where('name', $name)
            ->where('manufacturer_id', $manufacturerId)
            ->whereRaw("COALESCE(specification, '') = ?", [(string) $specification]);
    }

    /** Dikelompokkan per tipe. Jenis tanpa tipe di akhir. */
    #[Scope]
    protected function orderByType(Builder $query, string $direction = 'asc'): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';

        $query->orderByRaw("(SELECT lower(asset_types.name) FROM asset_types WHERE asset_types.id = catalog_items.type_id) {$direction} NULLS LAST")
            ->orderBy('catalog_items.type_id');
    }

    /** Memuat saldo dan jumlah yang sudah disetujui tetapi belum diserahkan. */
    #[Scope]
    protected function withStock(Builder $query): void
    {
        $query->with('stockBalance')->withSum(['borrowingItems as reserved_quantity' => fn (Builder $items) => $items->withoutGlobalScope(RuangScope::class)
            ->where('borrowing_type', BorrowingItem::TYPE_REQUEST)
            ->where('item_status', BorrowingItemStatus::Approved)], 'quantity_approved');
    }

    /** Angka di kartu katalog orang ini: tersedia, jumlah unit aktif, dan yang sedang dipinjam. Unit khusus guru tidak ikut di kartu siswa. */
    #[Scope]
    protected function withCardCounts(Builder $query, User $peminjam): void
    {
        $query->withCount([
            'assets as available_count' => fn (Builder $assets) => $assets->allocatable()->openTo($peminjam),
            'assets as total_count' => fn (Builder $assets) => $assets->shownTo($peminjam),
            'borrowingItems as issued_count' => fn (Builder $items) => $items->withoutGlobalScope(RuangScope::class)
                ->where('item_status', BorrowingItemStatus::Issued)
                ->whereHas('asset', fn (Builder $asset) => $asset->openTo($peminjam)),
        ]);
    }

    /** Hitungan petugas: menambah kolom available_count sesuai definisi BR-020 dan BR-021, termasuk unit khusus guru. */
    #[Scope]
    protected function withAvailableCount(Builder $query): void
    {
        $query->withCount(['assets as available_count' => fn (Builder $assets) => $assets->allocatable()]);
    }
}
