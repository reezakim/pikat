<?php

namespace App\Models;

use App\Enums\BorrowingItemStatus;
use App\Enums\ConditionStatus;
use App\Enums\OperationalStatus;
use App\Support\Demo\RuangScope;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Asset extends Model
{
    use HasFactory;

    public const MARK_VERIFY = 'Perlu verifikasi';

    public const MARK_FIXED = 'Penempatan tetap';

    public const MARK_TEACHER = 'Khusus Guru dan Kaprog';

    protected $fillable = [
        'catalog_item_id', 'location_id', 'inventory_number', 'serial_number', 'condition_status',
        'operational_status', 'notes', 'acquired_at', 'acquired_period', 'source_reference', 'is_active',
    ];

    // needs_verification, khusus_guru, source_unit, label_queued_at, dan labeled_at sengaja tidak fillable: hanya layanan yang mengisinya.
    protected $attributes = ['is_active' => true, 'needs_verification' => false, 'khusus_guru' => false];

    protected function casts(): array
    {
        return [
            'condition_status' => ConditionStatus::class,
            'operational_status' => OperationalStatus::class,
            'acquired_at' => 'date',
            'is_active' => 'boolean',
            'needs_verification' => 'boolean',
            'khusus_guru' => 'boolean',
            'label_queued_at' => 'datetime',
            'labeled_at' => 'datetime',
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

    /** Dari semua ruang demo (P35): unit yang dipegang ruang lain tetap tidak tersedia. */
    public function activeAllocations(): HasMany
    {
        return $this->borrowingItems()->withoutGlobalScope(RuangScope::class)->whereIn('item_status', BorrowingItemStatus::activeAllocations());
    }

    /** Unit yang dapat dialokasikan menurut BR-020 dan BR-021. */
    #[Scope]
    protected function allocatable(Builder $query): void
    {
        $query->where('assets.is_active', true)
            ->where('needs_verification', false)
            ->where('operational_status', OperationalStatus::Ready)
            ->whereIn('condition_status', [ConditionStatus::Good, ConditionStatus::Fair])
            ->whereDoesntHave('activeAllocations');
    }

    /**
     * Unit yang boleh dilihat dan dipinjam orang ini menurut tanda khusus_guru. Peminjamnya wajib disebut, supaya tempat
     * yang lupa diperbarui langsung galat, bukan membocorkan barang guru ke siswa.
     */
    #[Scope]
    protected function openTo(Builder $query, User $peminjam): void
    {
        $query->unless($peminjam->pinjamSepertiGuru(), fn (Builder $query) => $query->where('khusus_guru', false));
    }

    /** Unit yang ikut dihitung di katalog peminjam ini. Yang perlu verifikasi dan yang terpasang tetap tidak. */
    #[Scope]
    protected function shownTo(Builder $query, User $peminjam): void
    {
        $query->openTo($peminjam)
            ->where('assets.is_active', true)
            ->where('needs_verification', false)
            ->where('operational_status', '!=', OperationalStatus::PermanentPlacement);
    }

    /** Unit yang langsung bisa dipinjam siswa begitu tandanya "Perlu verifikasi" dilepas. */
    #[Scope]
    protected function openOnceVerified(Builder $query): void
    {
        $query->where('assets.is_active', true)
            ->where('needs_verification', true)
            ->where('khusus_guru', false)
            ->where('operational_status', OperationalStatus::Ready)
            ->whereIn('condition_status', [ConditionStatus::Good, ConditionStatus::Fair])
            ->whereHas('catalogItem', fn (Builder $item) => $item->loanKind()->where('is_borrowable', true));
    }

    public function isLabeled(): bool
    {
        return $this->labeled_at !== null;
    }

    public function isLabelQueued(): bool
    {
        return $this->label_queued_at !== null;
    }

    public function hasActiveAllocation(): bool
    {
        return $this->relationLoaded('activeAllocations')
            ? $this->activeAllocations->isNotEmpty()
            : $this->activeAllocations()->exists();
    }

    /** @return list<string> lencana di menu Aset */
    public function markers(): array
    {
        return [
            ...($this->needs_verification ? [self::MARK_VERIFY] : []),
            ...($this->operational_status === OperationalStatus::PermanentPlacement ? [self::MARK_FIXED] : []),
            ...($this->khusus_guru ? [self::MARK_TEACHER] : []),
        ];
    }

    /** Aturan openTo() untuk satu unit yang sudah dimuat. */
    public function isOpenTo(User $peminjam): bool
    {
        return ! $this->khusus_guru || $peminjam->pinjamSepertiGuru();
    }

    /** Alasan unit tidak bisa dialokasikan, atau null bila layak. */
    public function allocationBlockReason(): ?string
    {
        return $this->allocationBlock()[1] ?? null;
    }

    /** Alasan yang sama dalam bentuk pendek, untuk mengelompokkan unit di daftar. */
    public function allocationBlockLabel(): ?string
    {
        return $this->allocationBlock()[0] ?? null;
    }

    /** Kelayakan fisik dan operasional saja, tanpa melihat alokasi. */
    public function eligibilityBlockReason(): ?string
    {
        return $this->eligibilityBlock()[1] ?? null;
    }

    /** @return array{string, string}|null [label pendek, kalimat alasan] */
    private function allocationBlock(): ?array
    {
        return $this->eligibilityBlock()
            ?? ($this->hasActiveAllocation() ? ['Dialokasikan ke pengajuan lain', 'Unit ini baru saja dialokasikan ke pengajuan lain. Pilih unit lain.'] : null);
    }

    /** @return array{string, string}|null [label pendek, kalimat alasan] */
    private function eligibilityBlock(): ?array
    {
        if (! $this->is_active) {
            return ['Diarsipkan', 'Unit ini sudah diarsipkan.'];
        }

        // Mengalahkan status operasional apa pun.
        if ($this->needs_verification) {
            return [self::MARK_VERIFY, 'Unit ini perlu diverifikasi Toolman dulu sebelum bisa dipinjam.'];
        }

        if ($this->operational_status === OperationalStatus::PermanentPlacement) {
            return ['Terpasang tetap', "Unit ini terpasang tetap di {$this->location->name}."];
        }

        if (! $this->condition_status->isBorrowable()) {
            return $this->condition_status === ConditionStatus::Damaged
                ? ['Rusak berat', 'Unit ini tidak bisa dipinjam: kondisinya rusak berat.']
                : ['Kondisi belum diperiksa', 'Unit ini tidak bisa dipinjam: kondisinya belum diperiksa.'];
        }

        if ($this->operational_status !== OperationalStatus::Ready) {
            return [$this->operational_status->getLabel(), 'Unit ini tidak bisa dipinjam: '.mb_strtolower($this->operational_status->getLabel()).'.'];
        }

        return null;
    }
}
