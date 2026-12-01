<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use stdClass;

/**
 * Impor akun siswa. Atomik: satu galat membatalkan semuanya. Akun yang sudah ada tidak pernah diubah.
 */
class StudentImport
{
    public const PASSWORD_LENGTH = 10;

    // Tanpa 0, O, 1, l, dan I.
    public const PASSWORD_ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';

    private const USERNAME_MAX = 50;

    private const SUFFIX_MAX = 999;

    public function __construct(private AuditLogger $audit) {}

    /**
     * Hanya membaca. Tiap baris berstatus new, exists, atau error.
     *
     * @param  list<array{line: int, name: string, class: string, nis: string, error: ?string}>  $rows
     * @return list<array{line: int, name: string, class: string, nis: string, status: string, username: ?string, reason: ?string}>
     */
    public function plan(array $rows): array
    {
        $accounts = $this->accounts();
        $taken = $accounts->keyBy('username')->map(fn (): bool => true)->all();
        $nisCount = array_count_values(array_filter(array_column($rows, 'nis'), fn (string $nis): bool => $nis !== ''));
        $people = array_count_values(array_map(fn (array $row): string => $this->person($row['name'], $row['class']), $rows));
        $plan = [];

        // Baris ber-NIS lebih dulu, supaya nama pengguna turunan nama tidak merebut NIS siswa lain.
        $ordered = collect($rows)->sortBy(fn (array $row): int => $row['nis'] === '' ? 1 : 0);

        foreach ($ordered as $index => $row) {
            $error = $row['error'] ?? $this->invalid($row, $nisCount, $people);
            $existing = null;
            $username = null;

            if ($error === null) {
                [$existing, $error] = $row['nis'] !== ''
                    ? $this->matchByNis($row, $accounts)
                    : $this->matchByName($row, $accounts);
            }

            if ($error === null && $existing === null) {
                $username = $row['nis'] !== '' ? $row['nis'] : $this->usernameFromName($row['name'], $taken);
                $error = $username === null ? 'nama pengguna tidak bisa dibuat dari nama ini, isi NIS' : null;

                if ($username !== null) {
                    $taken[$username] = true;
                }
            }

            $plan[$index] = [
                'line' => $row['line'],
                'name' => $row['name'],
                'class' => $row['class'],
                'nis' => $row['nis'],
                'status' => match (true) {
                    $error !== null => 'error',
                    $existing !== null => 'exists',
                    default => 'new',
                },
                'username' => $existing?->username ?? $username,
                'reason' => $error,
            ];
        }

        ksort($plan);

        return array_values($plan);
    }

    /**
     * Menulis rencana tanpa galat. Kata sandi awal hanya dikembalikan, tidak disimpan di mana pun.
     *
     * @param  list<array{line: int, name: string, class: string, nis: string, status: string, username: ?string, reason: ?string}>  $plan
     * @return list<array{name: string, class: string, username: string, password: string}>
     */
    public function commit(array $plan, string $actor): array
    {
        $plan = collect($plan);

        if ($plan->contains('status', 'error')) {
            throw new WorkflowException('Masih ada galat, tidak ada akun yang dibuat.');
        }

        $new = $plan->where('status', 'new');

        if ($new->isEmpty()) {
            return [];
        }

        $role = Role::query()->where('name', RoleName::Student->value)->first()
            ?? throw new WorkflowException('Peran siswa belum ada. Jalankan pikat:setup lebih dulu.');

        $credentials = $new->map(fn (array $row): array => [
            'name' => $row['name'],
            'class' => $row['class'],
            'nis' => $row['nis'],
            'username' => $row['username'],
            'password' => $this->password(),
        ])->values();

        // Hash dihitung di luar transaksi karena lambat.
        $hashes = $credentials->map(fn (array $row): string => Hash::make($row['password']));

        // Impor atau pembuatan akun lain yang bersamaan ditangkap indeks unik dan membatalkan semuanya.
        DB::transaction(function () use ($credentials, $hashes, $role, $plan, $actor): void {
            foreach ($credentials as $index => $row) {
                (new User)->forceFill([
                    'role_id' => $role->id,
                    'name' => $row['name'],
                    'username' => $row['username'],
                    'password' => $hashes[$index],
                    'student_number' => $row['nis'] === '' ? null : $row['nis'],
                    'class_name' => $row['class'],
                    'is_active' => true,
                    'must_change_password' => true,
                ])->save();
            }

            $this->audit->record('user.imported', 'users', null, null, [
                'actor' => $actor,
                'created' => $credentials->count(),
                'skipped' => $plan->where('status', 'exists')->count(),
            ]);
        });

        return $credentials->map(fn (array $row): array => [
            'name' => $row['name'],
            'class' => $row['class'],
            'username' => $row['username'],
            'password' => $row['password'],
        ])->all();
    }

    /**
     * @param  array{line: int, name: string, class: string, nis: string, error: ?string}  $row
     * @param  array<array-key, int>  $nisCount
     * @param  array<array-key, int>  $people
     */
    private function invalid(array $row, array $nisCount, array $people): ?string
    {
        return match (true) {
            $row['name'] === '' => 'nama kosong',
            mb_strlen($row['name']) > 255 => 'nama lebih dari 255 karakter',
            $row['class'] === '' => 'kelas kosong',
            mb_strlen($row['class']) > 50 => 'kelas lebih dari 50 karakter',
            $row['nis'] !== '' && preg_match('/\A[0-9]+\z/', $row['nis']) !== 1 => 'NIS hanya boleh berisi angka',
            strlen($row['nis']) > 20 => 'NIS lebih dari 20 digit',
            $row['nis'] !== '' && $nisCount[$row['nis']] > 1 => 'NIS ganda di berkas',
            $row['nis'] === '' && $people[$this->person($row['name'], $row['class'])] > 1 => 'nama dan kelas sama dengan baris lain tanpa pembeda, isi NIS',
            default => null,
        };
    }

    /**
     * @param  array{name: string, class: string, nis: string}  $row
     * @param  Collection<int, stdClass>  $accounts
     * @return array{?stdClass, ?string}
     */
    private function matchByNis(array $row, Collection $accounts): array
    {
        $owner = $accounts->firstWhere('student_number', $row['nis']);
        // Siswa boleh mengoreksi NIS-nya sendiri, tetapi nama penggunanya tetap NIS awal.
        $match = $owner ?? $accounts->first(fn (stdClass $account): bool => $account->username === $row['nis']);

        if ($match !== null) {
            return match (true) {
                $match->is_student && $this->fold($match->name) === $this->fold($row['name']) => [$match, null],
                $owner !== null => [null, 'NIS sudah dipakai akun lain di database'],
                default => [null, 'nama pengguna (NIS) sudah dipakai akun lain'],
            };
        }

        // Akun tanpa NIS bisa saja orang yang sama. Jangan ditebak dan jangan digandakan.
        $same = $this->sameNameAndClass($row, $accounts)->first(fn (stdClass $account): bool => $account->student_number === null);

        return [null, $same === null ? null : "sudah ada akun {$same->username} dengan nama dan kelas sama tanpa NIS, isi NIS di akun itu dulu"];
    }

    /**
     * @param  array{name: string, class: string}  $row
     * @param  Collection<int, stdClass>  $accounts
     * @return array{?stdClass, ?string}
     */
    private function matchByName(array $row, Collection $accounts): array
    {
        $same = $this->sameNameAndClass($row, $accounts);

        return $same->count() > 1
            ? [null, 'ada beberapa akun dengan nama dan kelas ini, isi NIS']
            : [$same->first(), null];
    }

    /**
     * @param  array{name: string, class: string}  $row
     * @param  Collection<int, stdClass>  $accounts
     * @return Collection<int, stdClass>
     */
    private function sameNameAndClass(array $row, Collection $accounts): Collection
    {
        $person = $this->person($row['name'], $row['class']);

        return $accounts->filter(fn (stdClass $account): bool => $account->is_student && $account->person === $person)->values();
    }

    /** @param  array<array-key, bool>  $taken */
    private function usernameFromName(string $name, array $taken): ?string
    {
        $base = trim(Str::limit(Str::slug($name, '.'), self::USERNAME_MAX, ''), '.');

        if (preg_match('/\A[a-z0-9.]+\z/', $base) !== 1) {
            return null;
        }

        for ($number = 1; $number <= self::SUFFIX_MAX; $number++) {
            $suffix = $number === 1 ? '' : (string) $number;
            $candidate = substr($base, 0, self::USERNAME_MAX - strlen($suffix)).$suffix;

            if (! isset($taken[$candidate])) {
                return $candidate;
            }
        }

        return null;
    }

    private function password(): string
    {
        $password = '';
        $last = strlen(self::PASSWORD_ALPHABET) - 1;

        for ($i = 0; $i < self::PASSWORD_LENGTH; $i++) {
            $password .= self::PASSWORD_ALPHABET[random_int(0, $last)];
        }

        return $password;
    }

    /** @return Collection<int, stdClass> */
    private function accounts(): Collection
    {
        return DB::table('users')->join('roles', 'roles.id', '=', 'users.role_id')->orderBy('users.id')
            ->get(['users.username', 'users.name', 'users.class_name', 'users.student_number', 'roles.name as role'])
            ->each(function (stdClass $account): void {
                $account->is_student = $account->role === RoleName::Student->value;
                $account->person = $this->person($account->name, (string) $account->class_name);
            });
    }

    /** Hanya untuk membandingkan, tidak pernah disimpan. */
    private function person(string $name, string $class): string
    {
        return $this->fold($name)."\n".$this->fold($class);
    }

    private function fold(string $value): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $value)));
    }
}
