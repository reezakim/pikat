<?php

namespace App\Models;

use App\Enums\BorrowingItemStatus;
use App\Enums\ComponentStatus;
use App\Enums\FollowUpStatus;
use App\Enums\InspectionType;
use App\Enums\TrackingMode;
use App\Support\Kelengkapan;
use App\Support\Ringkas;
use App\Support\Satuan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class BorrowingItem extends Model
{
    public const TYPE_LOAN = 'loan';

    public const TYPE_REQUEST = 'request';

    protected $fillable = [
        'borrowing_id', 'catalog_item_id', 'tracking_mode_snapshot', 'asset_id', 'quantity_requested', 'quantity_approved',
        'quantity_issued', 'quantity_returned', 'quantity_consumed', 'unit_snapshot', 'unit_note_snapshot', 'item_status', 'after_cutoff', 'kelompok_snapshot',
    ];

    protected $attributes = ['borrowing_type' => self::TYPE_LOAN, 'after_cutoff' => false];

    /** borrower_id dan borrowing_type selalu disalin dari transaksinya, tidak pernah dari masukan. */
    protected static function booted(): void
    {
        static::creating(function (BorrowingItem $item): void {
            $borrowing = Borrowing::query()->toBase()->where('id', $item->borrowing_id)->first(['user_id', 'type']);
            $item->borrower_id = $borrowing?->user_id;
            $item->borrowing_type = $borrowing?->type ?? self::TYPE_LOAN;
        });
    }

    protected function casts(): array
    {
        return [
            'tracking_mode_snapshot' => TrackingMode::class,
            'item_status' => BorrowingItemStatus::class,
            'after_cutoff' => 'boolean',
            'quantity_approved' => 'integer',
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

    /** Kelengkapan yang dicatat saat unit ini diserahkan. */
    public function components(): HasMany
    {
        return $this->hasMany(BorrowingComponent::class)->orderBy('id');
    }

    public function followUp(): HasOne
    {
        return $this->hasOne(FollowUp::class);
    }

    /** Selama ada yang belum selesai, unitnya tidak bisa diperiksa. */
    public function hasUnresolvedComponents(): bool
    {
        return $this->components->contains(fn (BorrowingComponent $component): bool => $component->isUnresolved());
    }

    /** Kelengkapan yang benar-benar diserahkan dan hasilnya, atau null. */
    public function componentText(): ?string
    {
        return $this->components->where('issued_quantity', '>', 0)->map(fn (BorrowingComponent $component): string => $component->detail())->implode(', ') ?: null;
    }

    /** Kelengkapan yang membuat unit ini rusak: "Unit remote" atau "Unit utama dan unit remote", atau null. */
    public function damagedParts(): ?string
    {
        return Kelengkapan::gabung($this->components->where('verification_status', ComponentStatus::DamagedConfirmed));
    }

    /** Kabar kerusakan untuk siswa, tanpa dugaan penyebab dan catatan petugas. */
    public function studentDamageLine(): string
    {
        $parts = $this->damagedParts();

        return match (true) {
            $parts === null => $this->followUp->studentLine(),
            $this->followUp->status === FollowUpStatus::Forwarded => "{$parts} {$this->studentName()} rusak. Sudah dilaporkan ke Kaprog.",
            default => "{$parts} {$this->studentName()} rusak. {$this->followUp->studentLine()}",
        };
    }

    public function isRequest(): bool
    {
        return $this->borrowing_type === self::TYPE_REQUEST;
    }

    /** Jumlah dengan satuan dan kemasan saat diajukan. */
    public function quantityText(int $quantity): string
    {
        return Satuan::teks($quantity, $this->unit_snapshot, $this->unit_note_snapshot);
    }

    /** Jumlah yang berlaku: yang diberikan, atau yang diminta selama belum ada keputusan. */
    public function quantityLabel(): string
    {
        return $this->quantityText($this->quantity_approved ?? (int) $this->quantity_requested);
    }

    /** Diminta dan diberikan, untuk rincian. */
    public function quantityDetail(): string
    {
        $requested = 'diminta '.$this->quantityText((int) $this->quantity_requested);

        return $this->quantity_approved === null ? $requested : "{$requested}, diberikan ".$this->quantityText($this->quantity_approved);
    }

    /** Lencana "Setelah 13.00", atau null bila diajukan sebelum batas jam. Jam kelompok bisa berasal dari jenis lain. */
    public function cutoffLabel(): ?string
    {
        $time = $this->kelompok_snapshot === null ? $this->catalogItem->cutoffLabel() : null;

        return $this->after_cutoff ? 'Setelah '.($time ?? 'batas jam') : null;
    }

    /** Nama untuk siswa: kelompok saat diajukan, atau nama pendek jenisnya bila tanpa kelompok. */
    public function studentName(): string
    {
        return $this->kelompok_snapshot ?? Ringkas::nama($this->catalogItem);
    }

    /** Nama untuk petugas. Jenis yang tercatat baru pasti setelah unitnya dipilih. */
    public function staffName(): string
    {
        return $this->asset_id === null ? $this->studentName() : Ringkas::nama($this->catalogItem);
    }

    /** Baris dengan kunci yang sama diajukan dari satu kartu. */
    public function groupKey(): string
    {
        return CatalogItem::groupKey($this->kelompok_snapshot, $this->catalog_item_id);
    }

    /** Nama barang dengan nomor unit bila sudah dialokasikan. */
    public function unitLabel(): string
    {
        return $this->staffName().($this->asset ? " ({$this->asset->inventory_number})" : '');
    }
}
