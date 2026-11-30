<?php

namespace App\Policies;

use App\Models\Borrowing;
use App\Models\User;

class BorrowingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ($user->isOperator() || $user->isStudent());
    }

    public function view(User $user, Borrowing $borrowing): bool
    {
        return $user->isOperator()
            || ($user->is_active && $user->isStudent() && $borrowing->user_id === $user->id);
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->isStudent();
    }

    /** Menyetujui, menolak, menyerahkan, menerima kembali, dan memeriksa. */
    public function process(User $user): bool
    {
        return $user->isOperator();
    }

    public function update(): bool
    {
        return false;
    }

    public function delete(): bool
    {
        return false;
    }

    public function deleteAny(): bool
    {
        return false;
    }
}
