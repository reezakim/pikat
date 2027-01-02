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

    /** Aksi massal penempatan. Aset dipakai bersama semua ruang demo, jadi akun ruang demo tidak bisa menjalankannya. */
    public function changePlacement(User $user): bool
    {
        return $user->isOperator() && $user->demo_room_id === null;
    }

    /** Kelola antrean, cetak stiker QR A4, dan tandai pemasangan label aset (Admin, Kaprog, Toolman). */
    public function manageLabels(User $user): bool
    {
        return $user->isStaff();
    }
}
