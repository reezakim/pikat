<?php

namespace App\Policies;

use App\Models\User;

/** Dibaca petugas, ditulis layanan, tidak pernah diubah atau dihapus. */
class StockMovementPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function view(User $user): bool
    {
        return $user->isStaff();
    }

    public function create(): bool
    {
        return false;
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
