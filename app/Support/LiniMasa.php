<?php

namespace App\Support;

use App\Enums\BorrowingStatus;
use App\Models\Borrowing;

/** Langkah lini masa siswa. Pinjam: Diajukan sampai Selesai. Minta: Diajukan, Disetujui, Diserahkan. */
class LiniMasa
{
    /**
     * @return array<int, array{label: string, state: 'done'|'current'|'todo'|'stopped'}>
     */
    public static function untuk(Borrowing $borrowing): array
    {
        if (in_array($borrowing->status, [BorrowingStatus::Rejected, BorrowingStatus::Cancelled], true)) {
            return [
                ['label' => 'Diajukan', 'state' => 'done'],
                ['label' => $borrowing->status->getLabel(), 'state' => 'stopped'],
            ];
        }

        $labels = $borrowing->isRequest()
            ? ['Diajukan', 'Disetujui', 'Diserahkan']
            : ['Diajukan', self::disetujui($borrowing), 'Dipinjam', 'Dikembalikan', 'Selesai'];

        $current = match ($borrowing->status) {
            BorrowingStatus::PendingApproval => 0,
            BorrowingStatus::Approved => 1,
            BorrowingStatus::Active => 2,
            BorrowingStatus::Completed => 4,
            default => 3,
        };

        $steps = [];

        foreach ($labels as $index => $label) {
            $steps[] = ['label' => $label, 'state' => match (true) {
                $index < $current || $current === 4 => 'done',
                $index === $current => 'current',
                default => 'todo',
            }];
        }

        return $steps;
    }

    /** "Disetujui 3 dari 5 unit" bila disetujui sebagian. */
    private static function disetujui(Borrowing $borrowing): string
    {
        $diminta = $borrowing->items->count();
        $diberikan = $borrowing->grantedItems()->count();

        return $diberikan === $diminta ? 'Disetujui' : "Disetujui {$diberikan} dari {$diminta} unit";
    }
}
