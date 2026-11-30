<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AuditLogger
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(string $action, Model|string $subject, ?User $actor, ?array $before = null, ?array $after = null): void
    {
        AuditLog::create([
            'user_id' => $actor?->getKey(),
            'action' => $action,
            'subject_type' => $subject instanceof Model ? $subject->getTable() : $subject,
            'subject_id' => $subject instanceof Model ? $subject->getKey() : null,
            'before_data' => $before,
            'after_data' => $after,
            'ip_address' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }
}
