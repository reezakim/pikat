<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\User;

class AuditLogPolicy
{
    use Concerns\OperatorReadOnly;

    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->hasRole(RoleName::Admin);
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
    }
}
