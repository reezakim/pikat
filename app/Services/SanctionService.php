<?php

namespace App\Services;

use App\Enums\BorrowingItemStatus;
use App\Enums\InspectionType;
use App\Exceptions\WorkflowException;
use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Models\BorrowingSanction;
use App\Models\User;
use App\Notifications\SanksiDicabut;
use App\Notifications\SanksiDijatuhkan;
use App\Support\BlokirPinjam;
use App\Support\KelengkapanKurang;
use App\Support\Waktu;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Sanksi keterlambatan dan penahanan. Hanya untuk yang terkenaPenahanan(), yaitu siswa. Guru dan Kaprog tidak pernah ditahan.
 *
 * attempt() menulis waktu mulai dalam transaksinya sendiri. Jangan memanggilnya di dalam transaksi yang lalu
 * melempar pengecualian: penulisannya ikut dibatalkan dan siswa tidak pernah terkena sanksi.
 */
class SanctionService
{
    public const HOURS = 24;

    public function __construct(private AuditLogger $audit, private Pemberitahuan $kabar, private LoanComponents $components) {}

    /** Dipanggil saat barang diterima. Aman diulang: satu sanksi per transaksi. */
    public function registerLateReturn(Borrowing $borrowing): ?BorrowingSanction
    {
        if (! $borrowing->user->terkenaPenahanan()) {
            return null;
        }

        $late = $borrowing->approved_due_at !== null && $borrowing->items()
            ->whereHas('inspections', fn ($query) => $query
                ->where('inspection_type', InspectionType::Return)
                ->where('received_at', '>', $borrowing->approved_due_at))
            ->exists();

        if (! $late) {
            return null;
        }

        $sanction = BorrowingSanction::query()->firstOrCreate(
            ['borrowing_id' => $borrowing->id, 'reason' => BorrowingSanction::LATE_RETURN],
            ['user_id' => $borrowing->user_id, 'triggered_at' => now()],
        );

        if ($sanction->wasRecentlyCreated) {
            $this->audit->record('sanction.registered', $sanction, null, null, ['borrowing_id' => $borrowing->id, 'user_id' => $borrowing->user_id]);
            $this->kabar->ke($borrowing->user_id, new SanksiDijatuhkan($sanction->setRelation('borrowing', $borrowing)));
        }

        return $sanction;
    }

    /**
     * Siswa mencoba Pinjam atau Minta. Mengembalikan penolakan, atau null bila boleh.
     *
     * Sanksi yang menunggu dimulai dan tersimpan di sini, sebelum penolakannya disampaikan.
     */
    public function attempt(User $student): ?BlokirPinjam
    {
        if (! $student->terkenaPenahanan()) {
            return null;
        }

        // Barang atau kelengkapan yang belum kembali memblokir tanpa hitung mundur, jadi sanksi tidak dimulai dulu.
        if ($outstanding = $this->overdue($student) ?? $this->incomplete($student)) {
            return $outstanding;
        }

        $this->startIfPending($student);

        return $this->running($student);
    }

    public function refuseIfBlocked(User $student): void
    {
        if ($blokir = $this->attempt($student)) {
            throw new WorkflowException($blokir->pesan);
        }
    }

    /** Memulai semua sanksi menunggu dalam satu jendela, kecuali masih ada jendela yang berjalan. */
    public function startIfPending(User $student): void
    {
        DB::transaction(function () use ($student): void {
            // Dua klik cepat tidak memulai dua jendela.
            User::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();

            if ($student->sanctions()->running()->exists()) {
                return;
            }

            $startsAt = now()->startOfSecond();

            foreach ($student->sanctions()->pending()->orderBy('id')->get() as $sanction) {
                $sanction->update(['starts_at' => $startsAt, 'ends_at' => $startsAt->copy()->addHours(self::HOURS)]);
                $this->audit->record('sanction.started', $sanction, $student, null, [
                    'starts_at' => $startsAt->toIso8601String(),
                    'ends_at' => $sanction->ends_at->toIso8601String(),
                ]);
            }
        });
    }

    /** @return Collection<int, BorrowingSanction> sanksi yang sedang berjalan */
    public function activeFor(User $student): Collection
    {
        return $student->sanctions()->running()->with($this->relations())->orderBy('id')->get();
    }

    /** Keadaan untuk spanduk. Hanya membaca, tidak memulai apa pun. */
    public function state(User $student): ?BlokirPinjam
    {
        if (! $student->terkenaPenahanan()) {
            return null;
        }

        return $this->overdue($student) ?? $this->incomplete($student) ?? $this->running($student) ?? $this->pending($student);
    }

    public function release(BorrowingSanction $sanction, User $actor, ?string $reason): void
    {
        $reason = $this->authorizeRelease($actor, $reason);

        DB::transaction(function () use ($sanction, $actor, $reason): void {
            User::query()->whereKey($sanction->user_id)->lockForUpdate()->firstOrFail();
            $open = BorrowingSanction::query()->open()->whereKey($sanction->id)->lockForUpdate()->first()
                ?? throw new WorkflowException('Sanksi ini sudah selesai atau sudah dicabut.');

            $this->markReleased($open, $actor, $reason);
            $this->kabar->ke($open->user_id, new SanksiDicabut(collect([$open])), $actor);
        });
    }

    /** Mencabut semua sanksi terbuka, supaya siswa langsung bisa meminjam. */
    public function releaseAll(User $student, User $actor, ?string $reason): int
    {
        $reason = $this->authorizeRelease($actor, $reason);

        return DB::transaction(function () use ($student, $actor, $reason): int {
            User::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();
            $open = $student->sanctions()->open()->orderBy('id')->lockForUpdate()->get();

            if ($open->isEmpty()) {
                throw new WorkflowException('Akun ini tidak sedang kena sanksi.');
            }

            $open->each(fn (BorrowingSanction $sanction) => $this->markReleased($sanction, $actor, $reason));
            $this->kabar->ke($student, new SanksiDicabut($open), $actor);

            return $open->count();
        });
    }

    private function authorizeRelease(User $actor, ?string $reason): string
    {
        Gate::forUser($actor)->authorize('release', BorrowingSanction::class);

        $reason = trim((string) $reason);

        return $reason !== '' ? $reason : throw new WorkflowException('Alasan pencabutan wajib diisi.');
    }

    private function markReleased(BorrowingSanction $sanction, User $actor, string $reason): void
    {
        $before = $sanction->statusLabel();
        $sanction->update(['released_by' => $actor->id, 'released_at' => now(), 'release_reason' => $reason]);
        $this->audit->record('sanction.released', $sanction, $actor, ['status' => $before], ['reason' => $reason]);
    }

    private function overdue(User $student): ?BlokirPinjam
    {
        $items = BorrowingItem::query()
            ->where('borrower_id', $student->id)
            ->where('borrowing_type', BorrowingItem::TYPE_LOAN)
            ->where('item_status', BorrowingItemStatus::Issued)
            ->whereHas('borrowing', fn ($query) => $query->where('approved_due_at', '<', now()))
            ->with('catalogItem')->orderBy('id')->get();
        $names = $items->map(fn (BorrowingItem $item): string => $item->studentName())->unique()->implode(', ');

        return $items->isEmpty() ? null : new BlokirPinjam(
            BlokirPinjam::LEWAT_TENGGAT,
            __('peminjaman.blokir_terlambat', ['barang' => $names]),
            'Kembalikan '.($items->count() === 1 ? $names : "{$items->count()} unit").' sekarang',
            'Sudah terlambat'.($items->count() === 1 ? '' : ": {$names}").'. Belum bisa pinjam atau minta sampai dikembalikan.',
        );
    }

    /** Kewajiban yang belum selesai, bukan hukuman (BR-068). Lepas sendiri begitu Toolman menyelesaikan semuanya. */
    private function incomplete(User $student): ?BlokirPinjam
    {
        if (! config('pikat.tahan_kelengkapan')) {
            return null;
        }

        $parts = $this->components->outstanding($student);
        $missing = new KelengkapanKurang($parts);

        return $parts->isEmpty() ? null : new BlokirPinjam(
            BlokirPinjam::KELENGKAPAN,
            "{$missing->perintah()} ".__('peminjaman.sampai_beres'),
            $missing->judul(),
            __('peminjaman.sampai_beres'),
            kelengkapan: $missing->daftar(),
        );
    }

    private function running(User $student): ?BlokirPinjam
    {
        $sanctions = $this->activeFor($student);
        $until = $sanctions->max('ends_at');

        return $until === null ? null : new BlokirPinjam(
            BlokirPinjam::BERJALAN,
            "Kamu tidak bisa meminjam karena pernah terlambat mengembalikan {$this->causes($sanctions)}. "
                .'Tunggu '.Waktu::hitungMundur($until).' lagi, sampai '.Waktu::lengkap($until).'. Hanya Toolman yang bisa mencabutnya.',
            'Belum bisa pinjam atau minta',
            "Pernah terlambat mengembalikan {$this->causes($sanctions)}. Berakhir ".Waktu::lengkap($until).'. Hanya Toolman yang bisa mencabutnya.',
            $until,
        );
    }

    private function pending(User $student): ?BlokirPinjam
    {
        $sanctions = $student->sanctions()->pending()->with($this->relations())->orderBy('id')->get();

        return $sanctions->isEmpty() ? null : new BlokirPinjam(
            BlokirPinjam::MENUNGGU,
            "Sanksi menunggu karena terlambat mengembalikan {$this->causes($sanctions)}. Mulai berlaku "
                .self::HOURS.' jam saat kamu menekan Pinjam atau Minta.',
            'Sanksi '.self::HOURS.' jam menunggu',
            "Karena terlambat mengembalikan {$this->causes($sanctions)}. Mulai berlaku saat kamu menekan Pinjam atau Minta.",
        );
    }

    /** @param  Collection<int, BorrowingSanction>  $sanctions */
    private function causes(Collection $sanctions): string
    {
        return $sanctions->map(fn (BorrowingSanction $sanction): string => $sanction->studentCause())->implode(', ');
    }

    /** @return array<int, string> */
    private function relations(): array
    {
        return ['borrowing.items.catalogItem', 'borrowing.items.returnInspection'];
    }
}
