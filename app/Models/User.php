<?php

namespace App\Models;

use App\Enums\RoleName;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable implements FilamentUser, HasAvatar
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    protected $fillable = ['role_id', 'name', 'username', 'password', 'student_number', 'class_name', 'is_active'];

    // avatar_path dan must_change_password sengaja tidak fillable: hanya layanan yang mengisinya.
    protected $hidden = ['password', 'remember_token', 'avatar_path'];

    protected $with = ['role'];

    protected $attributes = ['is_active' => true, 'must_change_password' => false];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'last_login_at' => 'datetime',
        ];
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

    public function hasRole(RoleName ...$roles): bool
    {
        return in_array($this->role?->name, $roles, true);
    }

    public function isStudent(): bool
    {
        return $this->hasRole(RoleName::Student);
    }

    /** Petugas yang boleh memproses peminjaman. */
    public function isOperator(): bool
    {
        return $this->is_active && $this->hasRole(RoleName::Toolman, RoleName::Admin);
    }

    /** Semua peran petugas, termasuk Kaprog yang hanya membaca. */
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
        if (! $this->is_active) {
            return false;
        }

        return match ($panel->getId()) {
            'admin' => $this->hasRole(RoleName::Admin, RoleName::Toolman, RoleName::Kaprog),
            'student' => $this->isStudent(),
            default => false,
        };
    }
}
