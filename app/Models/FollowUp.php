<?php

namespace App\Models;

use App\Enums\ConditionStatus;
use App\Enums\DamageCause;
use App\Enums\FollowUpStatus;
use App\Support\Waktu;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Kasus kerusakan satu unit dalam satu peminjaman. Hanya layanan FollowUps yang menulis. */
class FollowUp extends Model
{
    protected $fillable = [
        'borrowing_item_id', 'asset_id', 'student_id', 'status', 'damage_notes', 'checkout_condition', 'return_condition',
        'forwarded_by', 'forwarded_at', 'forward_note', 'resolved_at', 'resolved_by', 'resolved_condition', 'closing_reason',
        'suspected_cause', 'student_statement',
    ];

    protected function casts(): array
    {
        return [
            'status' => FollowUpStatus::class,
            'suspected_cause' => DamageCause::class,
            'checkout_condition' => ConditionStatus::class,
            'return_condition' => ConditionStatus::class,
            'resolved_condition' => ConditionStatus::class,
            'forwarded_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function borrowingItem(): BelongsTo
    {
        return $this->belongsTo(BorrowingItem::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function forwarder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'forwarded_by');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(FollowUpMessage::class)->orderBy('id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(FollowUpPhoto::class)->orderBy('id');
    }

    /** Di ruang demo, petugas di luar ruang (misalnya Admin) tidak terbaca (P35). */
    private function namaPenyelesai(): string
    {
        return $this->resolver?->name ?? 'petugas';
    }

    public function isWithKaprog(): bool
    {
        return in_array($this->status, FollowUpStatus::withKaprog(), true);
    }

    /** Riwayat untuk petugas. Tetap tampil setelah aset diperbaiki. Kaprog tidak melihat dugaan penyebab pada kasusnya sendiri. */
    public function historyLine(?User $pembaca): string
    {
        $cause = $this->suspected_cause === null || ! $pembaca?->can('viewInternal', $this) ? '' : "Dugaan penyebab: {$this->suspected_cause->getLabel()}. ";

        return "Rusak saat dikembalikan (catatan: {$this->damage_notes}). {$cause}".match ($this->status) {
            FollowUpStatus::Open => 'Belum diteruskan ke Kaprog.',
            FollowUpStatus::Forwarded => 'Diteruskan ke Kaprog pada '.Waktu::tampil($this->forwarded_at).'.',
            FollowUpStatus::Notified => 'Kaprog sudah mengirim pesan ke peminjam.',
            FollowUpStatus::Resolved => 'Diperbaiki pada '.Waktu::tampil($this->resolved_at)." oleh {$this->namaPenyelesai()}, kondisi sekarang {$this->asset->condition_status->getLabel()}.",
            FollowUpStatus::WrittenOff => 'Ditutup tanpa perbaikan pada '.Waktu::tampil($this->resolved_at)." oleh {$this->namaPenyelesai()}: {$this->closing_reason}",
        };
    }

    /** Status untuk peminjam, tanpa catatan internal petugas. */
    public function studentLine(): string
    {
        return match ($this->status) {
            FollowUpStatus::Open => 'Kerusakan sudah dicatat Toolman.',
            FollowUpStatus::Forwarded => 'Laporan kerusakan sudah diteruskan ke Kaprog, menunggu tanggapan.',
            FollowUpStatus::Notified => 'Kaprog sudah menanggapi laporan kerusakan.',
            FollowUpStatus::Resolved => 'Barang sudah diperbaiki pada '.Waktu::tampil($this->resolved_at).'.',
            FollowUpStatus::WrittenOff => 'Laporan kerusakan sudah ditutup.',
        };
    }
}
