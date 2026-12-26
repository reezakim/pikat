<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum RoleName: string implements HasLabel
{
    case Admin = 'admin';
    case Toolman = 'toolman';
    case Kaprog = 'kaprog';
    case Student = 'student';
    case Teacher = 'teacher';

    /**
     * Urutan di menu Pengguna.
     *
     * @return list<self>
     */
    public static function displayOrder(): array
    {
        return [self::Student, self::Teacher, self::Toolman, self::Kaprog, self::Admin];
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Toolman => 'Toolman',
            self::Kaprog => 'Kaprog',
            self::Student => 'Siswa',
            self::Teacher => 'Guru',
        };
    }
}
