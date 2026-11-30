<?php

namespace App\Policies;

use App\Models\User;

/** Foto model dan aset dikelola Toolman dan Admin. Kaprog hanya melihat. */
class PhotoPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function view(User $user): bool
    {
        return $user->isStaff();
    }

    public function create(User $user): bool
    {
        return $user->isOperator();
    }

    public function update(User $user): bool
    {
        return $user->isOperator();
    }

    public function delete(User $user): bool
    {
        return $user->isOperator();
    }

    public function deleteAny(): bool
    {
        return false;
    }
}
