<?php

namespace App\Support\Demo;

use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\Borrowing;
use App\Models\BorrowingComponent;
use App\Models\BorrowingItem;
use App\Models\BorrowingSanction;
use App\Models\DueExtension;
use App\Models\FollowUp;
use App\Models\FollowUpMessage;
use App\Models\FollowUpPhoto;
use App\Models\Inspection;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Auth;

/**
 * Isolasi ruang demo (P35). Satu-satunya tempat yang menentukan data mana milik ruang mana.
 *
 * Dipasang dari AppServiceProvider hanya bila fitur demo menyala, jadi di server sekolah tidak ada scope sama sekali.
 * Pengguna yang punya demo_room_id hanya melihat baris ruangnya. Akun biasa, termasuk Admin, dan konsol melihat semuanya.
 *
 * Aset, katalog, stok, kategori, dan lokasi dipakai bersama. Hitungan ketersediaan harus melihat pinjaman semua ruang,
 * jadi relasi dan kueri untuk itu memakai withoutGlobalScope(RuangScope::class). Kueri DB::table() tidak terkena scope:
 * jangan menampilkan data orang lewat DB::table().
 *
 * @implements Scope<Model>
 */
final class RuangScope implements Scope
{
    /**
     * Kolom yang menunjuk siswa pemilik baris, atau [kolom, tabel induk, kolom siswa di induk].
     *
     * @var array<class-string<Model>, string|array{string, string, string}>
     */
    public const PETA = [
        User::class => 'id',
        Borrowing::class => 'user_id',
        BorrowingItem::class => 'borrower_id',
        BorrowingSanction::class => 'user_id',
        FollowUp::class => 'student_id',
        AuditLog::class => 'user_id',
        Approval::class => ['borrowing_id', 'borrowings', 'user_id'],
        DueExtension::class => ['borrowing_id', 'borrowings', 'user_id'],
        BorrowingComponent::class => ['borrowing_item_id', 'borrowing_items', 'borrower_id'],
        Inspection::class => ['borrowing_item_id', 'borrowing_items', 'borrower_id'],
        FollowUpMessage::class => ['follow_up_id', 'follow_ups', 'student_id'],
        FollowUpPhoto::class => ['follow_up_id', 'follow_ups', 'student_id'],
        StockMovement::class => ['borrowing_item_id', 'borrowing_items', 'borrower_id'],
    ];

    /** Memuat pengguna yang login juga memakai kueri User. Selama itu scope tidak dipasang, supaya tidak berputar. */
    private static bool $membaca = false;

    public static function pasang(): void
    {
        foreach (array_keys(self::PETA) as $model) {
            $model::addGlobalScope(new self);
        }

        // Akun yang dibuat dari dalam ruang (Toolman menambah siswa) ikut ruang itu, tidak menjadi akun biasa.
        User::creating(function (User $user): void {
            $user->demo_room_id ??= self::ruang();
        });
    }

    public static function terpasang(): bool
    {
        return User::hasGlobalScope(self::class);
    }

    /** Ruang pengguna yang sedang login, atau null untuk tamu, konsol, dan akun biasa. */
    public static function ruang(): ?int
    {
        if (self::$membaca) {
            return null;
        }

        self::$membaca = true;

        try {
            $user = Auth::user();
        } finally {
            self::$membaca = false;
        }

        return $user instanceof User ? $user->demo_room_id : null;
    }

    public function apply(Builder $builder, Model $model): void
    {
        $ruang = self::ruang();

        if ($ruang === null) {
            return;
        }

        // Grafik memakai alias tabel ("inspections AS kembali").
        $tabel = preg_split('/\s+as\s+/i', (string) $builder->getQuery()->from);
        $tabel = end($tabel);

        if ($model instanceof User) {
            $builder->where("{$tabel}.demo_room_id", $ruang);

            return;
        }

        $penghuni = fn (QueryBuilder $query) => $query->select('id')->from('users')->where('demo_room_id', $ruang);
        $peta = self::PETA[$model::class];

        if (is_string($peta)) {
            $builder->whereIn("{$tabel}.{$peta}", $penghuni);

            return;
        }

        [$kolom, $induk, $siswa] = $peta;
        $milik = fn (QueryBuilder $query) => $query->select('id')->from($induk)->whereIn($siswa, $penghuni);

        // Stok dipakai bersama: penambahan dan koreksi terlihat, serah-terima ruang lain tidak.
        $model instanceof StockMovement
            ? $builder->where(fn (Builder $query) => $query->whereNull("{$tabel}.{$kolom}")->orWhereIn("{$tabel}.{$kolom}", $milik))
            : $builder->whereIn("{$tabel}.{$kolom}", $milik);
    }
}
