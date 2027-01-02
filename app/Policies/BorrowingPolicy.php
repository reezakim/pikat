<?php

namespace App\Policies;

use App\Models\Borrowing;
use App\Models\User;

class BorrowingPolicy
{
    /**
     * Guru dan Kaprog sengaja tidak disebut: viewAny membuka menu Pengajuan di panel petugas, yang berisi pengajuan semua
     * orang. Pinjaman sendiri dibaca lewat view.
     */
    public function viewAny(User $user): bool
    {
        return $user->is_active && ($user->isOperator() || $user->isStudent());
    }

    public function view(User $user, Borrowing $borrowing): bool
    {
        return $user->isOperator()
            || ($user->is_active && $user->isBorrower() && $borrowing->user_id === $user->id);
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->isBorrower();
    }

    /** Menyetujui, menolak, menyerahkan, menerima kembali, dan memeriksa. */
    public function process(User $user): bool
    {
        return $user->isOperator();
    }

    /** Mencetak bukti peminjaman atau permintaan bahan (staf aktif: Admin, Kaprog, Toolman). */
    public function printReceipt(User $user): bool
    {
        return $user->isStaff();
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
