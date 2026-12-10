<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\User;

/** Hasil survei evaluasi hanya dibaca Admin. Respons dibuat lewat PenerimaSurvei dan impor Tally, tidak pernah diubah. */
class SurveyResponsePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->hasRole(RoleName::Admin);
    }

    public function view(User $user): bool
    {
        return $this->viewAny($user);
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
