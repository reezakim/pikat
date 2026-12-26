<?php

namespace App\Policies;

use App\Enums\FollowUpStatus;
use App\Enums\RoleName;
use App\Models\FollowUp;
use App\Models\User;

/** Toolman (dan Admin) meneruskan. Kaprog dan Admin menindaklanjuti. Toolman selebihnya hanya membaca. */
class FollowUpPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    /** Kasus yang belum diteruskan hanya urusan Toolman dan Admin. */
    public function view(User $user, FollowUp $followUp): bool
    {
        return $user->isOperator() || ($user->isStaff() && $followUp->status !== FollowUpStatus::Open);
    }

    public function forward(User $user): bool
    {
        return $user->isOperator();
    }

    /** Mengirim pesan dan menutup tanpa perbaikan. Kaprog tidak menangani kasus dari pinjamannya sendiri. */
    public function handle(User $user, FollowUp $followUp): bool
    {
        return $user->is_active
            && ($user->hasRole(RoleName::Admin) || ($user->hasRole(RoleName::Kaprog) && $followUp->student_id !== $user->id));
    }

    /** Dugaan penyebab, keterangan peminjam, dan catatan tambahan. Tidak pernah tampil ke peminjamnya, juga bila ia Kaprog. */
    public function viewInternal(User $user, FollowUp $followUp): bool
    {
        return $this->view($user, $followUp) && $followUp->student_id !== $user->id;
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
