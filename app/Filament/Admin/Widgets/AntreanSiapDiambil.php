<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\BorrowingStatus;
use App\Filament\Admin\Actions\BorrowingActions;
use Filament\Actions\Action;

class AntreanSiapDiambil extends AntreanPeminjaman
{
    protected function sebutan(): string
    {
        return 'Siap diambil';
    }

    protected function nada(): string
    {
        return 'siap';
    }

    protected function status(): BorrowingStatus
    {
        return BorrowingStatus::Approved;
    }

    protected function tombol(): Action
    {
        return BorrowingActions::checkout();
    }

    protected function teks(): array
    {
        return [
            'judul' => 'Siap diambil',
            'kosong' => 'Tidak ada barang yang menunggu diambil',
            'saran' => 'Setujui pengajuan agar barangnya masuk ke sini.',
        ];
    }
}
