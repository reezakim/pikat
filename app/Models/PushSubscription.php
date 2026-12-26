<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu perangkat yang menyalakan notifikasi HP (P48). Hanya App\Services\LanggananPush yang menulis. */
class PushSubscription extends Model
{
    protected $fillable = ['user_id', 'perangkat', 'endpoint', 'endpoint_hash', 'p256dh', 'auth', 'nama_perangkat'];

    // Siapa pun yang memegang alamat dan kuncinya bisa mengirimi perangkat itu.
    protected $hidden = ['perangkat', 'endpoint', 'endpoint_hash', 'p256dh', 'auth'];

    protected function casts(): array
    {
        return [
            'p256dh' => 'encrypted',
            'auth' => 'encrypted',
            'last_success_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
