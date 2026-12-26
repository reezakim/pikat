<?php

namespace App\Models;

use Closure;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sanksi keterlambatan. Statusnya dihitung dari waktu, tanpa penjadwal. Hanya SanctionService yang menulis. */
class BorrowingSanction extends Model
{
    public const LATE_RETURN = 'late_return';

    protected $fillable = [
        'user_id', 'borrowing_id', 'reason', 'triggered_at', 'starts_at', 'ends_at', 'released_by', 'released_at', 'release_reason',
    ];

    protected function casts(): array
    {
        return [
            'triggered_at' => 'datetime',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function borrowing(): BelongsTo
    {
        return $this->belongsTo(Borrowing::class);
    }

    public function releaser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
    }

    /** Menunggu atau sedang berjalan. */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereNull('released_at')
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->whereNull('released_at')->whereNull('starts_at');
    }

    #[Scope]
    protected function running(Builder $query): void
    {
        $query->whereNull('released_at')->where('ends_at', '>', now());
    }

    public function isRunning(): bool
    {
        return $this->released_at === null && (bool) $this->ends_at?->isFuture();
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->released_at !== null => 'Dicabut',
            $this->starts_at === null => 'Menunggu dimulai',
            $this->isRunning() => 'Berjalan',
            default => 'Selesai',
        };
    }

    public function statusColor(): string
    {
        return match ($this->statusLabel()) {
            'Berjalan' => 'danger',
            'Menunggu dimulai' => 'warning',
            default => 'gray',
        };
    }

    /** Penyebab untuk petugas, misal "Laptop ACER (PJM-20261201-0001)". */
    public function cause(): string
    {
        return $this->causeNamed(fn (BorrowingItem $item): string => $item->staffName(), $this->borrowing->itemSummary(...));
    }

    /** Penyebab untuk siswa, memakai nama kelompok. */
    public function studentCause(): string
    {
        return $this->causeNamed(fn (BorrowingItem $item): string => $item->studentName(), $this->borrowing->studentSummary(...));
    }

    /**
     * @param  Closure(BorrowingItem): string  $name
     * @param  Closure(): string  $fallback
     */
    private function causeNamed(Closure $name, Closure $fallback): string
    {
        $late = $this->borrowing->items->filter(fn (BorrowingItem $item): bool => $item->returnInspection?->received_at !== null
            && $this->borrowing->approved_due_at !== null
            && $item->returnInspection->received_at->gt($this->borrowing->approved_due_at));

        $names = $late->map($name)->unique()->implode(', ');

        return ($names !== '' ? $names : $fallback())." ({$this->borrowing->transaction_number})";
    }
}
