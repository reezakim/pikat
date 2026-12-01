<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Riwayat akun: semua kolom yang merujuk users. Akun dengan riwayat hanya boleh dinonaktifkan (BR-072). */
class AccountHistory
{
    public const BLOCKED = 'Akun punya riwayat, nonaktifkan saja';

    /**
     * Tes mencocokkan daftar ini dengan foreign key di PostgreSQL. audit_logs.subject_id sengaja tidak masuk:
     * setiap akun punya catatan "user.created" sebagai subjek. sessions bukan riwayat.
     *
     * @var array<string, list<string>>
     */
    public const REFERENCES = [
        'borrowings' => ['user_id', 'approved_by'],
        'borrowing_items' => ['borrower_id'],
        'approvals' => ['reviewer_id'],
        'inspections' => ['received_by', 'inspected_by'],
        'audit_logs' => ['user_id'],
        'photos' => ['uploaded_by'],
        'borrowing_sanctions' => ['user_id', 'released_by'],
        'due_extensions' => ['requested_by', 'decided_by'],
        'follow_ups' => ['student_id', 'forwarded_by', 'resolved_by'],
        'follow_up_messages' => ['sender_id'],
        'stock_movements' => ['created_by'],
    ];

    private const FLAG = 'has_history';

    /** Selalu membaca database. */
    public function exists(User $account): bool
    {
        return User::query()->whereKey($account->getKey())->whereRaw($this->expression())->exists();
    }

    /** Untuk tampilan: memakai hasil addFlag() bila ada, supaya daftar tidak menambah kueri per baris. */
    public function shown(User $account): bool
    {
        return (bool) ($account->getAttributes()[self::FLAG] ?? $this->exists($account));
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function addFlag(Builder $query): Builder
    {
        return $query->select('users.*')->selectRaw($this->expression().' AS '.self::FLAG);
    }

    /** Hanya dari konstanta di atas, tidak pernah dari masukan. */
    private function expression(): string
    {
        $checks = [];

        foreach (self::REFERENCES as $table => $columns) {
            foreach ($columns as $column) {
                $checks[] = "EXISTS (SELECT 1 FROM {$table} WHERE {$table}.{$column} = users.id)";
            }
        }

        return '('.implode(' OR ', $checks).')';
    }
}
