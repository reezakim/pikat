<?php

namespace App\Policies;

use App\Models\User;

/** Toolman dan Admin mengelola lewat StockRegistry dan StockService. Kaprog hanya melihat. */
class StockBalancePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function view(User $user): bool
    {
        return $user->isStaff();
    }

    /** Tambah jenis, ubah informasinya, tambah stok, dan koreksi. */
    public function manage(User $user): bool
    {
        return $user->isOperator();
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
