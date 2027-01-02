<?php

namespace App\Services;

use App\Enums\OperationalStatus;
use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Mengosongkan data operasional dan menyisakan akun Admin. Hanya untuk perintah konsol pikat:reset-bersih.
 *
 * Setiap tabel harus ada di tepat satu daftar di bawah. Tes menggagalkan tabel baru yang belum didaftarkan.
 */
class FreshReset
{
    public const ASSETS = 'Aset dan katalog';

    public const USERS = 'Akun selain Admin';

    /**
     * Baris Admin di users tidak disentuh, baris lainnya dihapus dengan DELETE.
     * demo_rooms dirujuk users, jadi ikut dikosongkan dengan DELETE setelah akunnya, bukan TRUNCATE (P35).
     * Penanda tangan rekap adalah pengaturan sekolah, bukan data operasional, jadi dipertahankan.
     * Masukan survei bukan data operasional: dipertahankan, user_id-nya menjadi null bila akunnya terhapus.
     */
    public const KEPT = ['migrations', 'roles', 'users', 'demo_rooms', 'survey_responses', 'rekap_penanda_tangan'];

    /** @var array<string, list<string>> */
    public const DELETED = [
        'Peminjaman, permintaan, dan turunannya' => [
            'borrowings', 'borrowing_items', 'borrowing_components', 'approvals', 'inspections', 'due_extensions', 'borrowing_sanctions', 'follow_ups', 'follow_up_messages', 'follow_up_photos',
        ],
        'Stok' => ['stock_balances', 'stock_movements'],
        'Audit log' => ['audit_logs'],
        // Termasuk HP milik Admin: notifikasinya dinyalakan lagi dari menu pengguna.
        'Notifikasi' => ['notifications', 'push_subscriptions'],
        // Dipertahankan dengan --simpan-aset.
        self::ASSETS => ['assets', 'catalog_items', 'asset_types', 'categories', 'locations', 'manufacturers', 'photos'],
    ];

    /** Dikosongkan setelah transaksi selesai. */
    public const TEMPORARY = ['sessions', 'scanner_sessions', 'cache', 'cache_locks', 'jobs', 'failed_jobs'];

    public const AUDIT_ACTION = 'reset-bersih dijalankan';

    public function __construct(private AuditLogger $audit) {}

    /** @return array<string, array<string, int>> [kelompok => [tabel => jumlah baris yang akan dihapus]] */
    public function counts(bool $keepAssets): array
    {
        $counts = array_map(
            fn (array $tables): array => collect($tables)->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->count()])->all(),
            $this->groups($keepAssets),
        );
        $counts[self::USERS] = ['users' => DB::table('users')->whereNotIn('id', $this->adminIds())->count()];

        return $counts;
    }

    public function activeAdmins(): int
    {
        return User::query()->whereRelation('role', 'name', RoleName::Admin->value)->active()->count();
    }

    public function admins(): int
    {
        return count($this->adminIds());
    }

    /** Unit yang statusnya menunjuk transaksi yang akan dihapus. Hanya berarti bila aset dipertahankan. */
    public function unitsInTransaction(): int
    {
        return DB::table('assets')->whereIn('operational_status', [
            OperationalStatus::Borrowed->value, OperationalStatus::PendingInspection->value,
        ])->count();
    }

    /**
     * @return array{counts: array<string, array<string, int>>, admins: int, warnings: list<string>}
     */
    public function run(bool $keepAssets, string $actor): array
    {
        if (! app()->runningInConsole()) {
            throw new RuntimeException('Reset bersih hanya boleh dijalankan dari konsol.');
        }

        [$counts, $files] = DB::transaction(function () use ($keepAssets, $actor): array {
            // Admin tidak boleh hilang di antara pemeriksaan dan penghapusan.
            DB::statement('LOCK TABLE users IN SHARE ROW EXCLUSIVE MODE');

            if ($this->activeAdmins() === 0) {
                throw new WorkflowException('Tidak ada Admin aktif. Reset dibatalkan supaya sistem tidak terkunci.');
            }

            $tables = array_merge(...array_values($this->groups($keepAssets)));
            $this->refuseSpreadingCascade($tables);

            $admins = $this->adminIds();
            $counts = $this->counts($keepAssets);
            $files = $this->files($keepAssets, $admins);

            // Nama tabel hanya dari konstanta di atas, tidak pernah dari masukan.
            DB::statement('TRUNCATE TABLE '.implode(', ', array_map(fn (string $table): string => "\"{$table}\"", $tables)).' RESTART IDENTITY CASCADE');

            if ($keepAssets) {
                // Kolom pengunggah wajib terisi, sedangkan pengunggahnya bisa ikut terhapus.
                DB::table('photos')->whereNotIn('uploaded_by', $admins)->update(['uploaded_by' => min($admins)]);
            }

            // Kunci asing RESTRICT membatalkan semuanya bila masih ada yang merujuk akun ini.
            DB::table('users')->whereNotIn('id', $admins)->delete();
            DB::table('demo_rooms')->delete();

            $this->audit->record(self::AUDIT_ACTION, 'system', null, null, [
                'actor' => $actor,
                'simpan_aset' => $keepAssets,
                'deleted' => array_map(array_sum(...), $counts),
                'admins' => count($admins),
            ]);

            return [$counts, $files];
        });

        return [
            'counts' => $counts,
            'admins' => $this->admins(),
            'warnings' => [...$this->deleteFiles($files), ...$this->clearTemporary()],
        ];
    }

    /** @return array<string, list<string>> */
    private function groups(bool $keepAssets): array
    {
        return $keepAssets ? array_diff_key(self::DELETED, [self::ASSETS => true]) : self::DELETED;
    }

    /** @return list<int> termasuk Admin yang diarsipkan */
    private function adminIds(): array
    {
        return DB::table('users')->join('roles', 'roles.id', '=', 'users.role_id')
            ->where('roles.name', RoleName::Admin->value)->orderBy('users.id')->pluck('users.id')->all();
    }

    /**
     * CASCADE juga mengosongkan tabel lain yang merujuk tabel di daftar, termasuk yang seharusnya dipertahankan.
     *
     * @param  list<string>  $tables
     */
    private function refuseSpreadingCascade(array $tables): void
    {
        $outside = DB::table('pg_constraint')->where('contype', 'f')
            ->selectRaw('DISTINCT conrelid::regclass::text AS asal, confrelid::regclass::text AS tujuan')->get()
            ->filter(fn (object $key): bool => in_array($key->tujuan, $tables, true) && ! in_array($key->asal, $tables, true))
            ->pluck('asal')->unique();

        if ($outside->isNotEmpty()) {
            throw new WorkflowException('Reset dibatalkan: tabel yang dipertahankan merujuk tabel yang dihapus ('.$outside->implode(', ').').');
        }
    }

    /**
     * Dibaca sebelum barisnya hilang.
     *
     * @param  list<int>  $admins
     * @return list<array{disk: string, path: string}>
     */
    private function files(bool $keepAssets, array $admins): array
    {
        $avatars = DB::table('users')->whereNotIn('id', $admins)->whereNotNull('avatar_path')->pluck('avatar_path')
            ->map(fn (string $path): array => ['disk' => AccountManager::AVATAR_DISK, 'path' => $path]);

        $photos = $keepAssets ? collect() : DB::table('photos')->get(['disk', 'path'])
            ->map(fn (object $photo): array => ['disk' => $photo->disk, 'path' => $photo->path]);

        // Kasusnya selalu terhapus, juga dengan --simpan-aset.
        $damage = DB::table('follow_up_photos')->pluck('path')
            ->map(fn (string $path): array => ['disk' => FollowUps::PHOTO_DISK, 'path' => $path]);

        return [...$avatars->all(), ...$photos->all(), ...$damage->all()];
    }

    /**
     * Barisnya sudah terhapus, jadi galat berkas hanya menjadi peringatan.
     *
     * @param  list<array{disk: string, path: string}>  $files
     * @return list<string>
     */
    private function deleteFiles(array $files): array
    {
        $failed = 0;

        foreach ($files as $file) {
            try {
                $deleted = Storage::disk($file['disk'])->delete($file['path']);
            } catch (Throwable) {
                $deleted = false;
            }

            if (! $deleted) {
                $failed++;
                Log::warning('Reset bersih: berkas gagal dihapus.', $file);
            }
        }

        return $failed === 0 ? [] : ["{$failed} berkas unggahan gagal dihapus. Daftarnya ada di log aplikasi."];
    }

    /** @return list<string> */
    private function clearTemporary(): array
    {
        try {
            foreach (self::TEMPORARY as $table) {
                DB::table($table)->delete();
            }

            // Untuk penyimpanan cache selain database.
            Cache::flush();
        } catch (Throwable $exception) {
            report($exception);

            return ['Sesi atau cache gagal dikosongkan. Jalankan php artisan cache:clear dan periksa log aplikasi.'];
        }

        return [];
    }
}
