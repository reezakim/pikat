<?php

namespace App\Services;

use App\Enums\BorrowingItemStatus;
use App\Enums\BulkTarget;
use App\Enums\OperationalStatus;
use App\Enums\StockMovementType;
use App\Models\BorrowingItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya definisi riwayat bermakna: yang menahan penghapusan akun maupun hapus massal data lain (BR-072).
 *
 * Tabel dan kolom hanya dari kelas ini, tidak pernah dari masukan.
 */
class MeaningfulHistory
{
    public const BLOCKED = 'Akun punya riwayat, arsipkan saja';

    /**
     * Rujukan ke users yang menahan penghapusan akun. Tes mencocokkannya, bersama ACCOUNT_IGNORED, dengan skema PostgreSQL.
     * audit_logs.subject_id tidak masuk: setiap akun punya catatan "user.created" sebagai subjek.
     *
     * @var array<string, array<string, list<string>>> [alasan => [tabel => kolom]]
     */
    public const ACCOUNT = [
        'punya peminjaman atau permintaan' => [
            'borrowings' => ['user_id', 'approved_by'],
            'borrowing_items' => ['borrower_id'],
            'borrowing_components' => ['resolved_by'],
            'approvals' => ['reviewer_id'],
            'inspections' => ['received_by', 'inspected_by'],
        ],
        'punya perpanjangan' => ['due_extensions' => ['requested_by', 'decided_by']],
        'punya sanksi' => ['borrowing_sanctions' => ['user_id', 'released_by']],
        'punya laporan kerusakan atau tindak lanjut' => [
            'follow_ups' => ['student_id', 'forwarded_by', 'resolved_by'],
            'follow_up_messages' => ['sender_id'],
        ],
        'punya pergerakan stok' => ['stock_movements' => ['created_by']],
        'mengunggah foto barang' => ['photos' => ['uploaded_by']],
        // Termasuk verifikasi aset. Catatan mengurus akun sendiri tidak dihitung.
        'punya catatan verifikasi atau pekerjaan lain' => ['audit_logs' => ['user_id']],
    ];

    /**
     * Rujukan ke users yang tidak menahan. Masukan survei tetap disimpan, rujukan akunnya menjadi null.
     * Langganan notifikasi HP ikut terhapus.
     *
     * @var array<string, list<string>>
     */
    public const ACCOUNT_IGNORED = [
        'sessions' => ['user_id'],
        'scanner_sessions' => ['user_id'],
        'users' => ['archived_by'],
        'survey_responses' => ['user_id'],
        'push_subscriptions' => ['user_id'],
    ];

    /** Catatan audit atas nama sendiri yang timbul hanya karena pemilik akun masuk dan mengurus akunnya. */
    public const OWN_ACCOUNT_AUDITS = ['user.password_changed', 'user.profile_updated'];

    private const FLAG = 'has_history';

    /** Selalu membaca database. */
    public function accountHasHistory(User $account): bool
    {
        return User::query()->whereKey($account->getKey())->whereRaw($this->accountExpression())->exists();
    }

    /** Untuk tampilan: memakai hasil addAccountFlag() bila ada, supaya daftar tidak menambah kueri per baris. */
    public function accountShown(User $account): bool
    {
        return (bool) ($account->getAttributes()[self::FLAG] ?? $this->accountHasHistory($account));
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function addAccountFlag(Builder $query): Builder
    {
        return $query->select('users.*')->selectRaw($this->accountExpression().' AS '.self::FLAG);
    }

    /**
     * Alasan menahan. Data dengan riwayat tidak pernah dihapus massal (BR-072).
     *
     * @param  array<int, int>  $ids
     * @return array<string, array<int, int>> [alasan => id yang ditahan]
     */
    public function reasons(BulkTarget $target, array $ids): array
    {
        return match ($target) {
            BulkTarget::Manufacturer => [
                'masih dipakai katalog' => $this->references('catalog_items', 'manufacturer_id', $ids),
            ],
            BulkTarget::Location => [
                'masih dipakai aset' => $this->references('assets', 'location_id', $ids),
                'masih dipakai saldo stok' => $this->references('stock_balances', 'location_id', $ids),
                'punya sub-lokasi' => $this->references('locations', 'parent_id', $ids),
            ],
            BulkTarget::Category => [
                'masih punya tipe' => $this->references('asset_types', 'category_id', $ids),
                'masih punya jenis katalog' => $this->references('catalog_items', 'category_id', $ids),
                'punya sub-kategori' => $this->references('categories', 'parent_id', $ids),
            ],
            BulkTarget::AssetType => [
                'masih dipakai katalog' => $this->references('catalog_items', 'type_id', $ids),
            ],
            BulkTarget::CatalogItem => $this->catalogChecks($ids),
            BulkTarget::Asset => [
                'sedang dipinjam' => [
                    ...$this->references('borrowing_items', 'asset_id', $ids, fn ($query) => $query->whereIn('item_status', BorrowingItemStatus::activeAllocations())),
                    ...$this->references('assets', 'id', $ids, fn ($query) => $query->whereIn('operational_status', [OperationalStatus::Borrowed, OperationalStatus::PendingInspection])),
                ],
                'pernah dipinjam atau diminta' => $this->references('borrowing_items', 'asset_id', $ids),
                'punya laporan kerusakan' => $this->references('follow_ups', 'asset_id', $ids),
                // Pembuatan lewat layar bukan perubahan. Impor dicatat tanpa subject_id.
                'pernah diverifikasi atau diubah petugas' => $this->references('audit_logs', 'subject_id', $ids,
                    fn ($query) => $query->where('subject_type', 'assets')->where('action', '<>', 'asset.created')),
            ],
            BulkTarget::Stock => $this->stockChecks($ids),
            BulkTarget::User => $this->accountChecks($ids),
        };
    }

    /**
     * @param  array<int, int>  $ids
     * @return array<string, array<int, int>>
     */
    private function catalogChecks(array $ids): array
    {
        return [
            'masih punya aset' => $this->references('assets', 'catalog_item_id', $ids),
            'punya peminjaman' => $this->references('borrowing_items', 'catalog_item_id', $ids, fn ($query) => $query->where('borrowing_type', '<>', BorrowingItem::TYPE_REQUEST)),
            'punya permintaan' => $this->references('borrowing_items', 'catalog_item_id', $ids, fn ($query) => $query->where('borrowing_type', BorrowingItem::TYPE_REQUEST)),
            'punya saldo stok' => $this->references('stock_balances', 'catalog_item_id', $ids),
            'punya pergerakan stok' => $this->references('stock_movements', 'catalog_item_id', $ids),
            'fotonya dipakai data lain' => $this->sharedPhotos($ids),
        ];
    }

    /**
     * Stok awal, penambahan, dan koreksi boleh ikut terhapus, serah-terima tidak.
     *
     * @param  array<int, int>  $ids  id saldo
     * @return array<string, array<int, int>>
     */
    private function stockChecks(array $ids): array
    {
        $balances = DB::table('stock_balances')->whereIntegerInRaw('id', $ids)->pluck('id', 'catalog_item_id')->all();
        $items = array_keys($balances);

        $checks = [
            'pernah ada serah-terima' => $this->references('stock_movements', 'catalog_item_id', $items, fn ($query) => $query->where('type', StockMovementType::Handover)),
            'pernah diminta' => $this->references('borrowing_items', 'catalog_item_id', $items),
            'masih punya aset' => $this->references('assets', 'catalog_item_id', $items),
            'fotonya dipakai data lain' => $this->sharedPhotos($items),
        ];

        return array_map(fn (array $found): array => array_map(fn (int $item): int => $balances[$item], $found), $checks);
    }

    /**
     * @param  array<int, int>  $ids
     * @return array<int, int>
     */
    private function references(string $table, string $column, array $ids, ?callable $where = null): array
    {
        return DB::table($table)->whereIntegerInRaw($column, $ids)
            ->when($where !== null, $where)
            ->distinct()->pluck($column)->all();
    }

    /**
     * Jenis yang fotonya masih terpasang di aset, atau menjadi sampul jenis lain.
     *
     * @param  array<int, int>  $items
     * @return array<int, int>
     */
    private function sharedPhotos(array $items): array
    {
        return DB::table('photos')->whereIntegerInRaw('catalog_item_id', $items)
            ->where(fn ($query) => $query
                ->whereExists(fn ($assets) => $assets->from('assets')->whereColumn('assets.photo_id', 'photos.id'))
                ->orWhereExists(fn ($covers) => $covers->from('catalog_items')->whereColumn('catalog_items.photo_id', 'photos.id')
                    ->whereColumn('catalog_items.id', '<>', 'photos.catalog_item_id')))
            ->distinct()->pluck('catalog_item_id')->all();
    }

    /**
     * @param  array<int, int>  $ids
     * @return array<string, array<int, int>>
     */
    private function accountChecks(array $ids): array
    {
        $checks = [];

        foreach (self::ACCOUNT as $reason => $tables) {
            $checks[$reason] = [];

            foreach ($tables as $table => $columns) {
                foreach ($columns as $column) {
                    $checks[$reason] = [...$checks[$reason], ...$this->references($table, $column, $ids, $table === 'audit_logs'
                        ? fn ($query) => $query->whereNotIn('action', self::OWN_ACCOUNT_AUDITS)
                        : null)];
                }
            }
        }

        return $checks;
    }

    /** Hanya dari konstanta di atas, tidak pernah dari masukan. */
    private function accountExpression(): string
    {
        $own = "'".implode("', '", self::OWN_ACCOUNT_AUDITS)."'";
        $checks = [];

        foreach (self::ACCOUNT as $tables) {
            foreach ($tables as $table => $columns) {
                foreach ($columns as $column) {
                    $extra = $table === 'audit_logs' ? " AND audit_logs.action NOT IN ({$own})" : '';
                    $checks[] = "EXISTS (SELECT 1 FROM {$table} WHERE {$table}.{$column} = users.id{$extra})";
                }
            }
        }

        return '('.implode(' OR ', $checks).')';
    }
}
