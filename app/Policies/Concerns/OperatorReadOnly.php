<?php

namespace App\Policies\Concerns;

use App\Models\User;

/** Catatan riwayat: hanya dibaca petugas, ditulis oleh layanan. */
trait OperatorReadOnly
{
    public function viewAny(User $user): bool
    {
        return $user->isOperator();
    }

    public function view(User $user): bool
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
