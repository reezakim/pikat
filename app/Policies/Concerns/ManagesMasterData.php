<?php

namespace App\Policies\Concerns;

use App\Models\User;

/** Data master dikelola Admin dan Toolman, diarsipkan, tidak pernah dihapus permanen. */
trait ManagesMasterData
{
    public function viewAny(User $user): bool
    {
        return $user->isOperator();
    }

    public function view(User $user): bool
    {
        return $user->isOperator();
    }

    public function create(User $user): bool
    {
        return $user->isOperator();
    }

    public function update(User $user): bool
    {
        return $user->isOperator();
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
