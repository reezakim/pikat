<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\User;

/**
 * Admin mengelola semua akun. Toolman mengelola akun siswa saja. Kaprog hanya membaca akun siswa.
 * Pemilik akun mengubah profilnya lewat updateProfile, bukan update.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function view(User $user, User $account): bool
    {
        return $this->isAdmin($user) || $user->is($account) || ($user->isStaff() && $account->isStudent());
    }

    public function create(User $user): bool
    {
        return $user->isOperator();
    }

    public function createWithRole(User $user, RoleName $role): bool
    {
        return $this->isAdmin($user) || ($user->isOperator() && $role === RoleName::Student);
    }

    public function update(User $user, User $account): bool
    {
        return $this->isAdmin($user) || ($user->isOperator() && $account->isStudent());
    }

    public function updateProfile(User $user, User $account): bool
    {
        return $user->is_active && $user->is($account);
    }

    /** Pemilik, Toolman, Admin, dan Kaprog. */
    public function viewAvatar(User $user, User $account): bool
    {
        return $user->is_active && ($user->is($account) || $user->isStaff());
    }

    public function delete(): bool
    {
        return false;
    }

    public function deleteAny(): bool
    {
        return false;
    }

    private function isAdmin(User $user): bool
    {
        return $user->is_active && $user->hasRole(RoleName::Admin);
    }
}
