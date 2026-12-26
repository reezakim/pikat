<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Models\Borrowing;
use App\Models\BorrowingSanction;
use App\Models\Role;
use App\Models\User;
use App\Support\Kelas;
use App\Support\Kunci;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/** Arsip akun: tidak bisa masuk dan tidak muncul di daftar, tetapi riwayatnya tetap. Haknya di UserPolicy. */
class AccountArchive
{
    private const REASON_MAX = 1000;

    public function __construct(private AuditLogger $audit, private LanggananPush $langganan) {}

    public function archive(User $account, User $actor, ?string $reason = null): void
    {
        Gate::forUser($actor)->authorize('viewArchive', User::class);
        $reason = $this->reason($reason);

        DB::transaction(function () use ($account, $actor, $reason): void {
            [$account, $actor] = $this->lock($account, $actor);

            if (! $account->is_active) {
                throw new WorkflowException('Akun ini sudah diarsipkan.');
            }

            Gate::forUser($actor)->authorize('archive', $account);
            $this->apply($account, $actor, $reason);
        });
    }

    /** Kata sandi lamanya mungkin sudah diketahui orang lain, jadi wajib diganti saat masuk. */
    public function restore(User $account, User $actor, ?string $reason = null): void
    {
        Gate::forUser($actor)->authorize('viewArchive', User::class);
        $reason = $this->reason($reason);

        DB::transaction(function () use ($account, $actor, $reason): void {
            [$account, $actor] = $this->lock($account, $actor);

            if ($account->is_active) {
                throw new WorkflowException('Akun ini tidak sedang diarsipkan.');
            }

            Gate::forUser($actor)->authorize('restore', $account);

            $before = [
                'archived_at' => $account->archived_at->toIso8601String(),
                'archived_by' => $account->archived_by,
                'reason' => $account->archive_reason,
            ];
            $account->forceFill(['archived_at' => null, 'archived_by' => null, 'archive_reason' => null, 'must_change_password' => true])->save();
            $this->audit->record('user.restored', $account, $actor, $before, ['reason' => $reason]);
        });
    }

    /** @return list<string> kewajiban yang belum selesai, untuk peringatan sebelum mengarsipkan satu akun */
    public function obligations(User $account): array
    {
        return array_keys(array_filter($this->openObligations([$account->id])));
    }

    /**
     * Hanya membaca.
     *
     * @param  array<string, mixed>  $class  tingkat, jurusan, rombel
     * @return array{label: string, archive: array<int, string>, skipped: array<int, array{name: string, reason: string}>}
     */
    public function previewClass(array $class, User $actor): array
    {
        Gate::forUser($actor)->authorize('archiveClass', User::class);

        return $this->inspectClass($this->classCriteria($class));
    }

    /**
     * @param  array<string, mixed>  $class
     * @return array{label: string, archived: int, skipped: array<int, array{name: string, reason: string}>}
     */
    public function archiveClass(array $class, string $confirmation, User $actor, ?string $reason = null): array
    {
        Gate::forUser($actor)->authorize('archiveClass', User::class);
        $criteria = $this->classCriteria($class);
        $label = $this->label($criteria);
        $reason = $this->reason($reason);

        if (Kunci::dari($confirmation) !== Kunci::dari($label)) {
            throw new WorkflowException("Ketik \"{$label}\" untuk mengonfirmasi. Tidak ada yang diarsipkan.");
        }

        return DB::transaction(function () use ($criteria, $label, $actor, $reason): array {
            $actor = User::query()->whereKey($actor->id)->lockForUpdate()->first() ?? throw new AuthorizationException;
            Gate::forUser($actor)->authorize('archiveClass', User::class);

            // Pengajuan pinjaman mengunci baris siswanya, jadi yang bersamaan menunggu di sini.
            $students = $this->students($criteria)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $plan = $this->inspectClass($criteria);
            $targets = array_intersect_key($plan['archive'], $students->all());

            if ($targets === []) {
                throw new WorkflowException("Tidak ada siswa kelas {$label} yang bisa diarsipkan.");
            }

            foreach (array_keys($targets) as $id) {
                $this->apply($students[$id], $actor, $reason, ['kelas' => $label]);
            }

            $this->audit->record('user.class_archived', 'users', $actor, null, [
                'kelas' => $label, 'reason' => $reason, 'ids' => array_keys($targets), 'skipped' => array_keys($plan['skipped']),
            ]);

            return ['label' => $label, 'archived' => count($targets), 'skipped' => $plan['skipped']];
        });
    }

    /** @param  array<string, mixed>  $extra */
    private function apply(User $account, User $actor, ?string $reason, array $extra = []): void
    {
        $account->forceFill(['archived_at' => now(), 'archived_by' => $actor->id, 'archive_reason' => $reason]);
        // Cookie "ingat saya" ikut tidak berlaku.
        $account->setRememberToken(Str::random(60));
        $account->save();

        DB::table(config('session.table', 'sessions'))->where('user_id', $account->id)->delete();
        $this->langganan->hapusSemua($account);
        $this->audit->record('user.archived', $account, $actor, null, ['reason' => $reason, ...$extra]);
    }

    /**
     * Semua Admin ikut dikunci: dua Admin yang saling mengarsipkan diproses bergantian.
     *
     * @return array{User, User} [akun, pelaku], dibaca ulang
     */
    private function lock(User $account, User $actor): array
    {
        $locked = User::query()
            ->where(fn (Builder $query) => $query->whereKey([$account->id, $actor->id])->orWhere('role_id', Role::idFor(RoleName::Admin)))
            ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        return [
            $locked->get($account->id) ?? throw new WorkflowException('Akun ini sudah dihapus.'),
            $locked->get($actor->id) ?? throw new AuthorizationException,
        ];
    }

    /**
     * @param  array{tingkat: int, jurusan: ?string, rombel: ?string}  $criteria
     * @return array{label: string, archive: array<int, string>, skipped: array<int, array{name: string, reason: string}>}
     */
    private function inspectClass(array $criteria): array
    {
        $names = $this->students($criteria)->orderByClass()->orderBy('name')->pluck('name', 'id')->all();
        $reasons = [];

        foreach ($this->openObligations(array_keys($names)) as $reason => $ids) {
            foreach ($ids as $id) {
                $reasons[$id][$reason] = $reason;
            }
        }

        $plan = ['label' => $this->label($criteria), 'archive' => [], 'skipped' => []];

        foreach ($names as $id => $name) {
            if (isset($reasons[$id])) {
                $plan['skipped'][$id] = ['name' => $name, 'reason' => implode(', ', $reasons[$id])];
            } else {
                $plan['archive'][$id] = $name;
            }
        }

        return $plan;
    }

    /**
     * @param  array<int, int>  $ids
     * @return array<string, array<int, int>>
     */
    private function openObligations(array $ids): array
    {
        return [
            'peminjaman atau permintaan belum selesai' => Borrowing::query()->unfinished()->whereIn('user_id', $ids)->distinct()->pluck('user_id')->all(),
            'sanksi aktif' => BorrowingSanction::query()->open()->whereIn('user_id', $ids)->distinct()->pluck('user_id')->all(),
        ];
    }

    /**
     * @param  array{tingkat: int, jurusan: ?string, rombel: ?string}  $criteria
     * @return Builder<User>
     */
    private function students(array $criteria): Builder
    {
        return User::query()->active()->where('role_id', Role::idFor(RoleName::Student))
            ->where('tingkat', $criteria['tingkat'])
            ->when($criteria['jurusan'] !== null, fn (Builder $query) => $query->where('jurusan', $criteria['jurusan']))
            ->when($criteria['rombel'] !== null, fn (Builder $query) => $query->where('rombel', $criteria['rombel']));
    }

    /**
     * @param  array<string, mixed>  $class
     * @return array{tingkat: int, jurusan: ?string, rombel: ?string}
     */
    private function classCriteria(array $class): array
    {
        $tingkat = (int) ($class['tingkat'] ?? 0);
        $jurusan = filled($class['jurusan'] ?? null) ? (string) $class['jurusan'] : null;
        $rombel = filled($class['rombel'] ?? null) ? (string) $class['rombel'] : null;

        if (! in_array($tingkat, Kelas::TINGKAT, true)) {
            throw new WorkflowException('Pilih tingkat kelas.');
        }

        if ($rombel !== null && $jurusan === null) {
            throw new WorkflowException('Pilih jurusan sebelum rombel.');
        }

        return ['tingkat' => $tingkat, 'jurusan' => $jurusan, 'rombel' => $rombel];
    }

    /** @param  array{tingkat: int, jurusan: ?string, rombel: ?string}  $criteria */
    private function label(array $criteria): string
    {
        return implode(' ', array_filter([(string) $criteria['tingkat'], $criteria['jurusan'], $criteria['rombel']], fn (?string $part): bool => $part !== null));
    }

    private function reason(?string $reason): ?string
    {
        $reason = trim((string) $reason);

        if (mb_strlen($reason) > self::REASON_MAX) {
            throw new WorkflowException('Alasan maksimal '.self::REASON_MAX.' karakter.');
        }

        return $reason === '' ? null : $reason;
    }
}
