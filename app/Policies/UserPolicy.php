<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\User;
use App\Services\MeaningfulHistory;

/**
 * Admin mengelola semua akun. Toolman mengelola akun siswa saja. Kaprog hanya membaca akun siswa.
 * Hapus, arsip, dan pulih hanya Admin, ditentukan managesLifecycle(). Akun dengan riwayat bermakna hanya bisa diarsipkan.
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

    /** Pemilik, Toolman, Admin, dan Kaprog. Petugas yang belum mengganti kata sandi awal hanya melihat fotonya sendiri. */
    public function viewAvatar(User $user, User $account): bool
    {
        return $user->is_active && ($user->is($account) || ($user->isStaff() && ! $user->must_change_password));
    }

    /** Siapa yang melihat tombol Hapus. Boleh tidaknya menghapus ditentukan delete. */
    public function offerDelete(User $user, User $account): bool
    {
        return $this->managesLifecycle($user) && ! $user->is($account) && ! $this->isLastActiveAdmin($account);
    }

    public function archive(User $user, User $account): bool
    {
        return $this->offerDelete($user, $account) && $account->is_active;
    }

    public function restore(User $user, User $account): bool
    {
        return $this->managesLifecycle($user) && ! $account->is_active;
    }

    public function viewArchive(User $user): bool
    {
        return $this->managesLifecycle($user);
    }

    public function archiveClass(User $user): bool
    {
        return $this->managesLifecycle($user);
    }

    public function bulkDelete(User $user): bool
    {
        return $this->managesLifecycle($user);
    }

    public function delete(User $user, User $account): bool
    {
        return $this->offerDelete($user, $account) && ! app(MeaningfulHistory::class)->accountHasHistory($account);
    }

    public function deleteAny(): bool
    {
        return false;
    }

    /** Satu tempat untuk mengubah siapa yang boleh menghapus, mengarsipkan, dan memulihkan akun. */
    private function managesLifecycle(User $user): bool
    {
        return $this->isAdmin($user);
    }

    private function isLastActiveAdmin(User $account): bool
    {
        return $this->isAdmin($account) && ! $account->hasOtherActivePeer();
    }

    private function isAdmin(User $user): bool
    {
        return $user->is_active && $user->hasRole(RoleName::Admin);
    }
}
