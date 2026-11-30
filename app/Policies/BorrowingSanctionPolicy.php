<?php

namespace App\Policies;

use App\Models\User;

/** Sanksi dibuat dan dimulai oleh sistem. Petugas hanya bisa mencabut. */
class BorrowingSanctionPolicy
{
    use Concerns\OperatorReadOnly;

    public function release(User $user): bool
    {
        return $user->isOperator();
    }
}
