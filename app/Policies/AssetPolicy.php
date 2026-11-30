<?php

namespace App\Policies;

use App\Models\User;

/** Dikelola Admin dan Toolman. Kaprog hanya membaca. */
class AssetPolicy
{
    use Concerns\ManagesMasterData;

    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function view(User $user): bool
    {
        return $user->isStaff();
    }
}
