<?php

namespace App\Policies;

use App\Models\User;

class RekapPenandaTanganPolicy
{
    /** Akun ruang demo ditolak: isinya dipakai bersama, jadi ketikan satu pengunjung akan tampil ke semua orang. */
    public function manage(User $user): bool
    {
        return $user->isOperator() && $user->demo_room_id === null;
    }
}
