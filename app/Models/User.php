<?php

namespace App\Models;

use App\Enums\RoleName;
use App\Services\RuangDemo;
use App\Support\Kelas;
use Database\Factories\UserFactory;
use Filament\Facades\Filament;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements FilamentUser, HasAvatar
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    // Notifikasi database untuk lonceng Filament (App\Notifications).
    use Notifiable;

    private const OTHER_ACTIVE_FLAG = 'has_other_active_peer';

    protected $fillable = ['role_id', 'name', 'username', 'password', 'student_number', 'class_name'];

    // avatar_path, must_change_password, dan kolom arsip sengaja tidak fillable: hanya layanan yang mengisinya.
    // demo_room_id juga tidak: hanya RuangDemo dan RuangScope.
    // tingkat, jurusan, dan rombel juga tidak: selalu hasil baca class_name.
    protected $hidden = ['password', 'remember_token', 'avatar_path'];

    protected $with = ['role'];

    protected $attributes = ['must_change_password' => false];

    /** Satu tempat untuk formulir, impor, dan seeder, supaya kolom turunan tidak pernah berbeda dari class_name. */
    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            if ($user->isDirty('class_name')) {
                $kelas = Kelas::baca($user->class_name);
                $user->tingkat = $kelas?->tingkat;
                $user->jurusan = $kelas?->jurusan;
                $user->rombel = $kelas?->rombel;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'archived_at' => 'datetime',
            'must_change_password' => 'boolean',
            'last_login_at' => 'datetime',
            'tingkat' => 'integer',
            'demo_room_id' => 'integer',
            'notification_sound' => 'boolean',
            'pengenalan_dilihat_at' => 'datetime',
        ];
    }

    /** Ruang demo (P35). Null untuk akun biasa. */
    public function demoRoom(): BelongsTo
    {
        return $this->belongsTo(DemoRoom::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function borrowings(): HasMany
    {
        return $this->hasMany(Borrowing::class);
    }

    public function sanctions(): HasMany
    {
        return $this->hasMany(BorrowingSanction::class);
    }

    /** Aktif berarti tidak diarsipkan. Hanya dibaca, diubah lewat AccountArchive. */
    protected function isActive(): Attribute
    {
        return Attribute::get(fn (): bool => $this->archived_at === null);
    }

    public function archiver(): BelongsTo
    {
        return $this->belongsTo(self::class, 'archived_by');
    }

    /** @param  Builder<User>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('users.archived_at');
    }

    /** @param  Builder<User>  $query */
    public function scopeArchived(Builder $query): void
    {
        $query->whereNotNull('users.archived_at');
    }

    /** Siswa yang kelasnya kosong atau tidak bisa dibaca. */
    public function hasUntidyClass(): bool
    {
        return $this->isStudent() && $this->tingkat === null;
    }

    /** @param  Builder<User>  $query */
    public function scopeUntidyClass(Builder $query): void
    {
        $query->whereNull('users.tingkat')->whereRelation('role', 'name', RoleName::Student->value);
    }

    /** @param  Builder<User>  $query */
    public function scopeOrderByRole(Builder $query): void
    {
        $cases = '';
        $names = [];

        foreach (RoleName::displayOrder() as $position => $role) {
            $cases .= " WHEN ? THEN {$position}";
            $names[] = $role->value;
        }

        $query->orderByRaw("(SELECT CASE roles.name{$cases} END FROM roles WHERE roles.id = users.role_id)", $names);
    }

    /**
     * 10, 11, 12, lalu jurusan dan rombel (TKJ 2 sebelum TKJ 10). Kelas yang belum rapi selalu di akhir.
     *
     * @param  Builder<User>  $query
     */
    public function scopeOrderByClass(Builder $query, string $direction = 'asc'): void
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';

        // Ejaan hanya mengurutkan kelas yang belum rapi. "xi tkj 1" dan "XI TKJ 1" adalah kelas yang sama.
        $untidy = 'CASE WHEN users.tingkat IS NULL THEN users.class_name END';

        foreach (['users.tingkat', 'users.jurusan', 'length(users.rombel)', 'users.rombel', $untidy] as $expression) {
            $query->orderByRaw("{$expression} {$direction} NULLS LAST");
        }
    }

    /**
     * Satu kata pencarian. XI dan 11 berarti tingkat yang sama, dan XI tidak ikut menemukan XII.
     *
     * @param  Builder<User>  $query
     */
    public function scopeClassMatches(Builder $query, string $word): void
    {
        $like = '%'.addcslashes($word, '%_\\').'%';
        $grade = Kelas::tingkat($word);

        $query->where(fn (Builder $query) => $grade === null
            ? $query->where('users.class_name', 'ilike', $like)
            : $query->where('users.tingkat', $grade)
                ->orWhere(fn (Builder $query) => $query->whereNull('users.tingkat')->where('users.class_name', 'ilike', $like)));
    }

    /**
     * Untuk daftar: tombol Hapus tidak menambah kueri per akun Admin. Dipakai setelah select users.*.
     *
     * @param  Builder<User>  $query
     */
    public function scopeWithOtherActivePeerFlag(Builder $query): void
    {
        $query->selectRaw('EXISTS (SELECT 1 FROM users AS lain WHERE lain.id <> users.id AND lain.role_id = users.role_id AND lain.archived_at IS NULL) AS '.self::OTHER_ACTIVE_FLAG);
    }

    /** Masih ada akun aktif lain dengan peran yang sama. */
    public function hasOtherActivePeer(): bool
    {
        return (bool) ($this->getAttributes()[self::OTHER_ACTIVE_FLAG]
            ?? self::query()->whereKeyNot($this->getKey())->where('role_id', $this->role_id)->active()->exists());
    }

    public function hasRole(RoleName ...$roles): bool
    {
        return in_array($this->role?->name, $roles, true);
    }

    /**
     * Saklar "Suara notifikasi". Pilihan pengguna (notification_sound) mengalahkan bawaan peran:
     * nyala untuk Guru dan semua petugas, mati untuk siswa.
     */
    public function suaraNotifikasiAktif(): bool
    {
        return $this->notification_sound ?? ! $this->isStudent();
    }

    /** Suara untuk tombol "Coba suara": yang paling sering didengar peran itu. */
    public function suaraNotifikasiCoba(): string
    {
        return $this->isStudent() || $this->isTeacher() ? 'lembut' : 'penting';
    }

    public function isStudent(): bool
    {
        return $this->hasRole(RoleName::Student);
    }

    public function isTeacher(): bool
    {
        return $this->hasRole(RoleName::Teacher);
    }

    /** Guru dan Kaprog meminjam dengan aturan yang sama. Kaprog di ruang demo publik tidak ikut meminjam. */
    public function pinjamSepertiGuru(): bool
    {
        return $this->isTeacher() || ($this->hasRole(RoleName::Kaprog) && $this->demo_room_id === null);
    }

    /** Semua yang boleh meminjam lewat panel peminjam. */
    public function isBorrower(): bool
    {
        return $this->isStudent() || $this->pinjamSepertiGuru();
    }

    /**
     * Tertahan saat terlambat, saat kelengkapannya kurang, dan selama sanksi. Hanya siswa.
     * Satu-satunya tempat aturan ini ditulis. SanctionService dan notifikasi membacanya.
     */
    public function terkenaPenahanan(): bool
    {
        return $this->isStudent();
    }

    /** Teks di bawah atau di belakang nama peminjam. */
    public function keteranganPeminjam(): string
    {
        return self::keterangan($this->role?->name, $this->class_name);
    }

    /** Sama dengan keteranganPeminjam(), untuk kueri yang tidak memuat modelnya. */
    public static function keterangan(?RoleName $peran, ?string $kelas): string
    {
        return $peran === null || $peran === RoleName::Student
            ? (filled($kelas) ? $kelas : 'Kelas belum diisi')
            : $peran->getLabel();
    }

    /** Petugas yang boleh memproses peminjaman. */
    public function isOperator(): bool
    {
        return $this->is_active && $this->hasRole(RoleName::Toolman, RoleName::Admin);
    }

    /** Semua peran petugas, termasuk Kaprog yang hanya membaca di panel petugas. */
    public function isStaff(): bool
    {
        return $this->is_active && $this->hasRole(RoleName::Admin, RoleName::Toolman, RoleName::Kaprog);
    }

    /** Parameter v berubah saat foto diganti, supaya browser memuat foto baru. */
    public function getFilamentAvatarUrl(): ?string
    {
        return $this->avatar_path === null
            ? null
            : route('media.avatar', ['user' => $this->id, 'v' => substr(sha1($this->avatar_path), 0, 8)]);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        // Akun ruang demo hanya hidup bersama isolasinya: bila fitur demo dimatikan, akunnya tidak bisa masuk (P35).
        if (! $this->is_active || ($this->demo_room_id !== null && ! RuangDemo::aktif())) {
            return false;
        }

        return match ($panel->getId()) {
            'admin' => $this->hasRole(RoleName::Admin, RoleName::Toolman, RoleName::Kaprog),
            'student' => $this->isBorrower(),
            default => false,
        };
    }

    /**
     * Panel utama akun ini. Null bila tidak ada, misalnya akun diarsipkan.
     * Panel petugas lebih dulu, karena Kaprog bisa membuka keduanya.
     */
    public function panelSendiri(): ?Panel
    {
        foreach (['admin', 'student'] as $id) {
            $panel = Filament::getPanel($id);

            if ($this->canAccessPanel($panel)) {
                return $panel;
            }
        }

        return null;
    }
}
