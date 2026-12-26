<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\BorrowingStatus;
use App\Filament\Admin\Actions\BorrowingActions;
use Filament\Actions\Action;

class AntreanPersetujuan extends AntreanPeminjaman
{
    protected function sebutan(): string
    {
        return 'Persetujuan';
    }

    protected function status(): BorrowingStatus
    {
        return BorrowingStatus::PendingApproval;
    }

    protected function tombol(): Action
    {
        return BorrowingActions::review();
    }

    protected function teks(): array
    {
        return [
            'judul' => 'Menunggu persetujuan',
            'kosong' => 'Tidak ada pengajuan baru',
            'saran' => 'Pengajuan siswa akan muncul di sini.',
        ];
    }
}
