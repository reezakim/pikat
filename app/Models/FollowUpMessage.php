<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pesan satu arah dari Kaprog atau Admin ke siswa. */
class FollowUpMessage extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['follow_up_id', 'sender_id', 'body', 'read_at'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime', 'created_at' => 'datetime'];
    }

    public function followUp(): BelongsTo
    {
        return $this->belongsTo(FollowUp::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    #[Scope]
    protected function forStudent(Builder $query, User $student): void
    {
        $query->whereHas('followUp', fn (Builder $followUp) => $followUp->where('student_id', $student->id));
    }

    #[Scope]
    protected function unread(Builder $query): void
    {
        $query->whereNull('read_at');
    }
}
