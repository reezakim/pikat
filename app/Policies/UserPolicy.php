<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\User;
use App\Services\MeaningfulHistory;

/**
 * Admin mengelola semua akun. Toolman mengelola akun siswa dan Guru. Kaprog hanya membaca keduanya.
 * Hapus, arsip, dan pulih hanya Admin, ditentukan managesLifecycle(). Akun dengan riwayat bermakna hanya bisa diarsipkan.
 * Pemilik akun mengubah profilnya lewat updateProfile, bukan update.
 */
class UserPolicy
{
    /** Akun yang dilihat Toolman dan Kaprog, dan yang dikelola Toolman. Dipakai juga oleh UserResource::getEloquentQuery(). */
    public const DILIHAT_PETUGAS = [RoleName::Student, RoleName::Teacher];

    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function view(User $user, User $account): bool
    {
        return $this->isAdmin($user) || $user->is($account) || ($user->isStaff() && $account->hasRole(...self::DILIHAT_PETUGAS));
    }

    public function create(User $user): bool
    {
        return $user->isOperator();
    }

    public function createWithRole(User $user, RoleName $role): bool
    {
        // Ruang demo publik hanya berisi Siswa, Toolman, dan Kaprog.
        if ($role === RoleName::Teacher && $user->demo_room_id !== null) {
            return false;
        }

        return $this->isAdmin($user) || ($user->isOperator() && in_array($role, self::DILIHAT_PETUGAS, true));
    }

    public function update(User $user, User $account): bool
    {
        return $this->isAdmin($user) || ($user->isOperator() && $account->hasRole(...self::DILIHAT_PETUGAS));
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
