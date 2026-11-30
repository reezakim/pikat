<?php

namespace App\Models;

use App\Enums\ExtensionStatus;
use App\Support\Waktu;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Permintaan tambah tenggat. Hanya DueExtensionService yang menulis. */
class DueExtension extends Model
{
    protected $fillable = [
        'borrowing_id', 'requested_by', 'previous_due_at', 'requested_due_at', 'granted_due_at',
        'reason', 'status', 'decided_by', 'decided_at', 'decision_note',
    ];

    protected function casts(): array
    {
        return [
            'status' => ExtensionStatus::class,
            'previous_due_at' => 'datetime',
            'requested_due_at' => 'datetime',
            'granted_due_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    public function borrowing(): BelongsTo
    {
        return $this->belongsTo(Borrowing::class);
    }

    /** Kalimat status untuk siswa. */
    public function summary(): string
    {
        return match ($this->status) {
            ExtensionStatus::Pending => 'Minta sampai '.Waktu::tampil($this->requested_due_at).', menunggu keputusan Toolman.',
            ExtensionStatus::Approved => 'Disetujui sampai '.Waktu::tampil($this->granted_due_at).'.',
            ExtensionStatus::Rejected => 'Ditolak: '.$this->decision_note,
        };
    }
}
