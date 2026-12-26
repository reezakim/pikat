<?php

namespace App\Policies;

use App\Models\FollowUpMessage;
use App\Models\User;

class FollowUpMessagePolicy
{
    /** Hanya peminjam penerimanya. */
    public function read(User $user, FollowUpMessage $message): bool
    {
        return $user->is_active && $user->isBorrower() && $message->followUp->student_id === $user->id;
    }
}
