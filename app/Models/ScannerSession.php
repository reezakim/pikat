<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sesi pairing sementara untuk mode HP Remote Scanner milik seorang staf. */
class ScannerSession extends Model
{
    protected $fillable = [
        'user_id',
        'token_hash',
        'channel_key',
        'expires_at',
        'revoked_at',
        'last_seen_at',
        'last_scan_seq',
        'last_scan_code',
        'last_scan_at',
    ];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'last_scan_seq' => 'integer',
            'last_scan_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @param  Builder<ScannerSession>  $query */
    public function scopeAktif(Builder $query): void
    {
        $query->whereNull('revoked_at')->where('expires_at', '>', now());
    }

    public function masihAktif(): bool
    {
        return $this->revoked_at === null && $this->expires_at->isFuture();
    }

    public function sudahTerhubung(): bool
    {
        return $this->last_seen_at !== null;
    }
}
