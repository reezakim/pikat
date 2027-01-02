<?php

namespace App\Models;

use App\Enums\ConditionStatus;
use App\Enums\InspectionResult;
use App\Enums\InspectionType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Inspection extends Model
{
    protected $fillable = [
        'borrowing_item_id', 'inspection_type', 'received_by', 'inspected_by', 'received_at',
        'completed_at', 'overall_result', 'condition_status', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'inspection_type' => InspectionType::class,
            'overall_result' => InspectionResult::class,
            'condition_status' => ConditionStatus::class,
            'received_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function borrowingItem(): BelongsTo
    {
        return $this->belongsTo(BorrowingItem::class);
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }
}
