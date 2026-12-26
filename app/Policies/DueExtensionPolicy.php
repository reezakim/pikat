<?php

namespace App\Policies;

use App\Models\Borrowing;
use App\Models\User;

class DueExtensionPolicy
{
    use Concerns\OperatorReadOnly;

    /** Hanya peminjamnya sendiri. */
    public function request(User $user, Borrowing $borrowing): bool
    {
        return $user->is_active && $user->isBorrower() && $borrowing->user_id === $user->id;
    }

    public function decide(User $user): bool
    {
        return $user->isOperator();
    }
}
