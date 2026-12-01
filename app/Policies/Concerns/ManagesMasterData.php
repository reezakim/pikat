<?php

namespace App\Policies\Concerns;

use App\Enums\RoleName;
use App\Models\User;

/** Data master dikelola Admin dan Toolman, diarsipkan. Hapus massal hanya Admin, lewat BulkDeletion. */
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

    /** Hapus massal dan gabungkan. Yang punya riwayat tetap ditahan BulkDeletion. */
    public function bulkDelete(User $user): bool
    {
        return $user->is_active && $user->hasRole(RoleName::Admin);
    }
}
