<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Foto kerusakan, hanya untuk petugas. Masuk bersama laporannya lewat layanan FollowUps dan tidak bisa diubah. */
class FollowUpPhoto extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['follow_up_id', 'path'];

    protected $hidden = ['path'];

    public function followUp(): BelongsTo
    {
        return $this->belongsTo(FollowUp::class);
    }

    public function url(): string
    {
        return route('media.kerusakan', ['photo' => $this->id]);
    }
}
