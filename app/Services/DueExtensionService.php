<?php

namespace App\Services;

use App\Enums\BorrowingStatus;
use App\Enums\ExtensionStatus;
use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Models\Borrowing;
use App\Models\DueExtension;
use App\Models\User;
use App\Notifications\TambahWaktuDiminta;
use App\Notifications\TambahWaktuDisetujui;
use App\Notifications\TambahWaktuDitolak;
use App\Support\Waktu;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Tambah tenggat (BR-037).
 *
 * Baris transaksi selalu dikunci lebih dulu, sama dengan BorrowingWorkflow::receive(), supaya tidak berbalapan.
 */
class DueExtensionService
{
    private const ONE_PENDING = 'Masih ada permintaan tambah waktu yang menunggu keputusan.';

    public function __construct(private AuditLogger $audit, private Pemberitahuan $kabar) {}

    public function request(Borrowing $borrowing, User $student, CarbonInterface $dueAt, ?string $reason): DueExtension
    {
        Gate::forUser($student)->authorize('request', [DueExtension::class, $borrowing]);

        $reason = $this->reason($reason, 'Alasan tambah waktu wajib diisi.');

        try {
            return DB::transaction(function () use ($borrowing, $student, $dueAt, $reason): DueExtension {
                $borrowing = Borrowing::query()->lockForUpdate()->findOrFail($borrowing->id);

                if ($block = $this->blockReason($borrowing)) {
                    throw new WorkflowException($block);
                }

                $this->ensureLater($dueAt, $borrowing);

                $extension = $borrowing->extensions()->create([
                    'requested_by' => $student->id,
                    'previous_due_at' => $borrowing->approved_due_at,
                    'requested_due_at' => $dueAt,
                    'reason' => $reason,
                    'status' => ExtensionStatus::Pending,
                ]);

                $this->audit->record('extension.requested', $extension, $student, null, [
                    'borrowing_id' => $borrowing->id,
                    'previous_due_at' => $borrowing->approved_due_at->toIso8601String(),
                    'requested_due_at' => $extension->requested_due_at->toIso8601String(),
                ]);

                $extension->setRelation('borrowing', $borrowing);
                $this->kabar->kePeran(RoleName::Toolman, new TambahWaktuDiminta($extension), $student);

                return $extension;
            });
        } catch (UniqueConstraintViolationException) {
            throw new WorkflowException(self::ONE_PENDING);
        }
    }

    /** Toolman atau Admin boleh mengubah jam yang diminta. */
    public function approve(DueExtension $extension, User $actor, CarbonInterface $grantedDueAt): DueExtension
    {
        return $this->decide($extension, $actor, function (DueExtension $extension, Borrowing $borrowing) use ($actor, $grantedDueAt): void {
            $this->ensureLater($grantedDueAt, $borrowing);

            if (! $grantedDueAt->isFuture()) {
                throw new WorkflowException(__('peminjaman.galat_baru_setelah_sekarang'));
            }

            $before = $borrowing->approved_due_at;

            $extension->update([
                'previous_due_at' => $before,
                'granted_due_at' => $grantedDueAt,
                'status' => ExtensionStatus::Approved,
                'decided_by' => $actor->id,
                'decided_at' => now(),
            ]);
            $borrowing->update(['approved_due_at' => $grantedDueAt]);

            $this->audit->record('extension.approved', $extension, $actor,
                ['approved_due_at' => $before->toIso8601String()],
                ['approved_due_at' => $grantedDueAt->toIso8601String(), 'borrowing_id' => $borrowing->id],
            );
            $this->kabar->ke($borrowing->user_id, new TambahWaktuDisetujui($extension->setRelation('borrowing', $borrowing)), $actor);
        });
    }

    /** Tenggat tetap, jadi keterlambatan tetap memicu sanksi. */
    public function reject(DueExtension $extension, User $actor, ?string $reason): DueExtension
    {
        Gate::forUser($actor)->authorize('decide', DueExtension::class);

        $reason = $this->reason($reason, 'Alasan penolakan wajib diisi supaya peminjam tahu langkah berikutnya.');

        return $this->decide($extension, $actor, function (DueExtension $extension, Borrowing $borrowing) use ($actor, $reason): void {
            $extension->update([
                'status' => ExtensionStatus::Rejected,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'decision_note' => $reason,
            ]);

            $this->audit->record('extension.rejected', $extension, $actor, null, ['borrowing_id' => $borrowing->id, 'reason' => $reason]);
            $this->kabar->ke($borrowing->user_id, new TambahWaktuDitolak($extension->setRelation('borrowing', $borrowing)), $actor);
        });
    }

    /** Alasan tidak bisa mengajukan sekarang, atau null bila bisa. Dipakai juga untuk menampilkan tombol. */
    public function blockReason(Borrowing $borrowing): ?string
    {
        $extensions = $borrowing->extensions;

        return match (true) {
            $borrowing->status !== BorrowingStatus::Active => 'Tambah waktu hanya untuk barang yang sedang dipinjam.',
            $borrowing->approved_due_at->isPast() => __('peminjaman.galat_tambah_waktu_terlambat'),
            $extensions->contains('status', ExtensionStatus::Pending) => self::ONE_PENDING,
            $extensions->last()?->status === ExtensionStatus::Rejected => __('peminjaman.galat_tambah_waktu_ditolak'),
            default => null,
        };
    }

    /** @param  Closure(DueExtension, Borrowing): void  $change */
    private function decide(DueExtension $extension, User $actor, Closure $change): DueExtension
    {
        Gate::forUser($actor)->authorize('decide', DueExtension::class);

        return DB::transaction(function () use ($extension, $change): DueExtension {
            $borrowing = Borrowing::query()->lockForUpdate()->findOrFail($extension->borrowing_id);
            $extension = DueExtension::query()->lockForUpdate()->findOrFail($extension->id);

            if ($extension->status !== ExtensionStatus::Pending) {
                throw new WorkflowException("Permintaan ini sudah diputuskan: {$extension->status->getLabel()}.");
            }

            $change($extension, $borrowing);

            return $extension;
        });
    }

    private function ensureLater(CarbonInterface $dueAt, Borrowing $borrowing): void
    {
        if (! $dueAt->gt($borrowing->approved_due_at)) {
            throw new WorkflowException(__('peminjaman.galat_baru_setelah_lama', ['waktu' => Waktu::tampil($borrowing->approved_due_at)]));
        }
    }

    private function reason(?string $reason, string $message): string
    {
        $reason = trim((string) $reason);

        return $reason !== '' ? $reason : throw new WorkflowException($message);
    }
}
