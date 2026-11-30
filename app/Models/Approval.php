<?php

namespace App\Models;

use App\Enums\ApprovalDecision;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Approval extends Model
{
    protected $fillable = ['borrowing_id', 'reviewer_id', 'decision', 'reason', 'decided_at'];

    protected function casts(): array
    {
        return ['decision' => ApprovalDecision::class, 'decided_at' => 'datetime'];
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }
}
