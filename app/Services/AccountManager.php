<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Models\Role;
use App\Models\User;
use App\Support\Push;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use SensitiveParameter;
use Throwable;

/** Pembuatan, perubahan, dan penghapusan akun. Kata sandi dan isi foto tidak pernah masuk audit log. */
class AccountManager
{
    public const AVATAR_DISK = 'local';

    public const NIS_TAKEN = 'NIS ini sudah dipakai akun lain, hubungi Toolman.';

    public const NIS_FORMAT = 'NIS hanya boleh berisi angka, maksimal 20 digit.';

    public const CLASS_REQUIRED = 'Kelas wajib diisi untuk akun siswa.';

    public const OWN_PASSWORD = 'Kata sandi akun sendiri diganti lewat Profil saya, dengan kata sandi lama.';

    public const PASSWORD_MIN = 10;

    public const PASSWORD_MAX = 72;

    private const AVATAR_SIDE = 512;

    private const AUDITED = ['role_id', 'name', 'username', 'student_number', 'class_name'];

    /** Yang boleh dikirim Toolman untuk akun siswa dan Guru. Nama pengguna dan peran tidak termasuk. */
    private const TOOLMAN_EDITABLE = ['name', 'class_name', 'student_number', 'avatar', 'password'];

    public function __construct(private AuditLogger $audit, private ImageProcessor $images, private MeaningfulHistory $history, private AccountEraser $eraser, private LanggananPush $langganan) {}

    /** @param  array<string, mixed>  $data */
    public function create(array $data, User $actor): User
    {
        $role = Role::findOrFail($data['role_id'])->name;
        Gate::forUser($actor)->authorize('createWithRole', [User::class, $role]);

        $avatar = Arr::pull($data, 'avatar');
        $data = $this->withoutStudentData($this->normalize($data), $role);
        $this->requireClass($role === RoleName::Student, $data['class_name'] ?? null);

        return $this->guardNis(fn (): User => DB::transaction(function () use ($data, $actor, $avatar): User {
            // Kata sandinya diketahui petugas, jadi wajib diganti pemiliknya.
            $user = (new User)->fill($data)->forceFill(['must_change_password' => true]);
            $user->save();
            $changed = $this->replaceAvatar($user, $avatar);
            $this->audit->record('user.created', $user, $actor, null, [...$user->only(self::AUDITED), 'avatar_changed' => $changed]);

            return $user;
        }));
    }

    /** @param  array<string, mixed>  $data */
    public function update(User $user, array $data, User $actor): User
    {
        // Peran dibaca ulang dari database, bukan dari objek yang mungkin sudah diubah pemanggil.
        $user->refresh();
        Gate::forUser($actor)->authorize('update', $user);

        if (isset($data['role_id']) && (int) $data['role_id'] !== $user->role_id) {
            Gate::forUser($actor)->authorize('createWithRole', [User::class, Role::findOrFail($data['role_id'])->name]);
        }

        if (! $actor->hasRole(RoleName::Admin)) {
            $data = Arr::only($data, self::TOOLMAN_EDITABLE);
        }

        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        // Akun sendiri hanya lewat Profil saya, yang meminta kata sandi lama.
        if (isset($data['password']) && $user->is($actor)) {
            throw new WorkflowException(self::OWN_PASSWORD);
        }

        $losesAdmin = isset($data['role_id']) && (int) $data['role_id'] !== Role::idFor(RoleName::Admin);

        if ($user->is($actor) && $losesAdmin) {
            throw new WorkflowException('Anda tidak bisa menurunkan peran akun sendiri.');
        }

        $avatar = Arr::pull($data, 'avatar');
        $role = Role::findOrFail($data['role_id'] ?? $user->role_id)->name;
        $data = $this->withoutStudentData($this->normalize($data), $role);
        $this->requireClass($role === RoleName::Student, array_key_exists('class_name', $data) ? $data['class_name'] : $user->class_name);

        return $this->guardNis(fn (): User => DB::transaction(function () use ($user, $data, $actor, $avatar): User {
            // Akun bisa dihapus Admin lain selagi formulir dibuka. Tanpa kunci, foto barunya tertinggal tanpa pemilik.
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $before = $user->only(self::AUDITED);

            if (isset($data['password'])) {
                $user->forceFill(['must_change_password' => true]);
            }

            $user->update($data);
            if (isset($data['password'])) {
                // Kata sandi diatur ulang karena perangkat lamanya mungkin dipegang orang lain.
                $this->langganan->hapusSemua($user);
            }
            $avatarChanged = $this->replaceAvatar($user, $avatar);
            $this->audit->record('user.updated', $user, $actor, $before, [
                ...$user->only(self::AUDITED),
                'password_changed' => isset($data['password']),
                'avatar_changed' => $avatarChanged,
            ]);

            return $user;
        }));
    }

    /** Hapus permanen, hanya untuk akun tanpa riwayat bermakna. */
    public function delete(User $user, User $actor): void
    {
        Gate::forUser($actor)->authorize('offerDelete', $user);

        try {
            DB::transaction(function () use ($user, $actor): void {
                // Admin ikut dikunci: dua Admin yang saling menghapus diproses bergantian.
                // Kunci akun menahan catatan baru yang merujuknya sampai transaksi ini selesai.
                $locked = User::query()
                    ->where(fn ($query) => $query->whereKey($user->id)->orWhere('role_id', Role::idFor(RoleName::Admin)))
                    ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

                $account = $locked->get($user->id) ?? throw new WorkflowException('Akun ini sudah dihapus.');
                $actor = $locked->get($actor->id) ?? throw new AuthorizationException;
                Gate::forUser($actor)->authorize('offerDelete', $account);

                if ($this->history->accountHasHistory($account)) {
                    throw new WorkflowException(MeaningfulHistory::BLOCKED.'.');
                }

                Gate::forUser($actor)->authorize('delete', $account);

                $before = ['id' => $account->id, 'username' => $account->username, 'role' => $account->role->name->value];
                $avatar = $account->avatar_path;

                $this->eraser->erase([$account->id]);
                $this->audit->record('user.deleted', $account, $actor, $before);

                if ($avatar !== null) {
                    DB::afterCommit(fn () => $this->discardAvatar($avatar));
                }
            });
        } catch (QueryException $exception) {
            // Jaring pengaman: rujukan yang belum ada di MeaningfulHistory tetap ditahan foreign key.
            if (in_array((string) $exception->getCode(), ['23001', '23503'], true)) {
                throw new WorkflowException(MeaningfulHistory::BLOCKED.'.');
            }

            throw $exception;
        }
    }

    /**
     * Pemilik akun mengubah profilnya sendiri. Kunci selain daftar putih diabaikan.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateProfile(User $user, array $data, User $actor): User
    {
        $user->refresh();
        Gate::forUser($actor)->authorize('updateProfile', $user);

        // NIS hanya untuk siswa.
        $data = Arr::only($data, $user->isStudent() ? ['name', 'student_number', 'avatar'] : ['name', 'avatar']);
        $avatar = Arr::pull($data, 'avatar');
        $data = $this->normalize($data);

        return $this->guardNis(fn (): User => DB::transaction(function () use ($user, $data, $actor, $avatar): User {
            $before = $user->only(['name', 'student_number']);
            $user->update($data);
            $avatarChanged = $this->replaceAvatar($user, $avatar);
            $this->audit->record('user.profile_updated', $user, $actor, $before, [
                ...$user->only(['name', 'student_number']),
                'avatar_changed' => $avatarChanged,
            ]);

            return $user;
        }));
    }

    /** Ganti kata sandi sendiri. Kata sandi lama wajib benar. */
    public function changePassword(
        User $user,
        #[SensitiveParameter] string $current,
        #[SensitiveParameter] string $new,
        User $actor,
    ): void {
        $user->refresh();
        Gate::forUser($actor)->authorize('updateProfile', $user);

        if (! Hash::check($current, $user->password)) {
            throw new WorkflowException('Kata sandi lama salah.');
        }

        if (mb_strlen($new) < self::PASSWORD_MIN || strlen($new) > self::PASSWORD_MAX) {
            throw new WorkflowException('Kata sandi baru minimal '.self::PASSWORD_MIN.' dan maksimal '.self::PASSWORD_MAX.' karakter.');
        }

        if (hash_equals($current, $new)) {
            throw new WorkflowException('Kata sandi baru harus berbeda dari kata sandi lama.');
        }

        DB::transaction(function () use ($user, $new, $actor): void {
            $user->forceFill(['password' => $new, 'must_change_password' => false])->save();
            $this->langganan->hapusSemua($user, kecuali: Push::perangkat());
            $this->audit->record('user.password_changed', $user, $actor);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalize(array $data): array
    {
        foreach (['name', 'student_number', 'class_name'] as $key) {
            if (array_key_exists($key, $data)) {
                $value = trim((string) $data[$key]);
                $data[$key] = $value === '' ? null : $value;
            }
        }

        if (array_key_exists('name', $data) && ($data['name'] === null || mb_strlen($data['name']) > 255)) {
            throw new WorkflowException('Nama wajib diisi, maksimal 255 karakter.');
        }

        if (isset($data['student_number']) && preg_match('/\A[0-9]{1,20}\z/', $data['student_number']) !== 1) {
            throw new WorkflowException(self::NIS_FORMAT);
        }

        return $data;
    }

    /**
     * Akun Guru tidak punya NIS dan kelas, juga bila dikirim paksa atau perannya baru dipindah dari siswa.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withoutStudentData(array $data, RoleName $role): array
    {
        return $role === RoleName::Teacher ? [...$data, 'student_number' => null, 'class_name' => null] : $data;
    }

    private function requireClass(bool $isStudent, ?string $className): void
    {
        if ($isStudent && blank($className)) {
            throw new WorkflowException(self::CLASS_REQUIRED);
        }
    }

    /** Indeks unik tetap menjadi penentu bila dua permintaan masuk bersamaan. */
    private function guardNis(Closure $callback): User
    {
        try {
            return $callback();
        } catch (UniqueConstraintViolationException $exception) {
            if (str_contains($exception->getMessage(), 'users_student_number_unique')) {
                throw new WorkflowException(self::NIS_TAKEN);
            }

            throw $exception;
        }
    }

    /** Barisnya sudah terhapus, jadi galat berkas hanya dilaporkan. */
    private function discardAvatar(string $path): void
    {
        try {
            if (! Storage::disk(self::AVATAR_DISK)->delete($path)) {
                throw new RuntimeException("Foto profil akun terhapus masih tertinggal: {$path}");
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /** Foto lama dihapus hanya setelah perubahan tersimpan. */
    private function replaceAvatar(User $user, mixed $avatar): bool
    {
        if (! $avatar instanceof UploadedFile) {
            return false;
        }

        $jpeg = $this->images->toJpeg($avatar, self::AVATAR_SIDE);
        $disk = Storage::disk(self::AVATAR_DISK);
        $old = $user->avatar_path;
        $path = "avatars/{$user->id}-".Str::lower(Str::random(20)).'.jpg';

        if (! $disk->put($path, $jpeg)) {
            throw new WorkflowException('Foto gagal disimpan. Coba lagi.');
        }

        DB::afterRollBack(fn () => $disk->delete($path));
        $user->forceFill(['avatar_path' => $path])->save();

        if ($old !== null) {
            DB::afterCommit(fn () => $disk->delete($old));
        }

        return true;
    }
}
