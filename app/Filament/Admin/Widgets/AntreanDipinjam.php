<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\BorrowingStatus;
use App\Filament\Admin\Actions\BorrowingActions;
use Filament\Actions\Action;

class AntreanDipinjam extends AntreanPeminjaman
{
    protected function sebutan(): string
    {
        return 'Dipinjam';
    }

    protected function nada(): string
    {
        return 'pinjam';
    }

    protected function status(): BorrowingStatus
    {
        return BorrowingStatus::Active;
    }

    protected function tombol(): Action
    {
        return BorrowingActions::receive();
    }

    protected function teks(): array
    {
        return [
            'judul' => 'Sedang dipinjam',
            'kosong' => 'Tidak ada barang yang sedang dipinjam',
            'saran' => __('peminjaman.saran_dipinjam'),
        ];
    }
}
