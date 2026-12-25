<?php

namespace App\Services;

use App\Enums\ConditionStatus;
use App\Enums\InspectionResult;
use App\Enums\RoleName;
use App\Models\Asset;
use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Models\FollowUp;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Transaksi contoh untuk akun siswa demo. Dibuat lewat layanan yang sama dengan layar, dengan jam dimundurkan.
 *
 * Urutannya penting: siswa demo hanya satu, dan pinjaman terlambat atau sanksi yang berjalan menolak pengajuan baru.
 */
class DemoScenario
{
    public const NORMAL = 'Pinjam normal';

    public const LATE = 'Pinjam lalu terlambat (sanksi)';

    public const EXTENSION = 'Tambah waktu';

    public const DAMAGED = 'Dikembalikan rusak (tindak lanjut Kaprog)';

    private const REQUEST = 'Minta normal';

    private const REQUEST_LENGTH = 'Minta per meter';

    public function __construct(
        private DemoAssetSource $assets,
        private BorrowingWorkflow $loans,
        private ConsumableWorkflow $consumables,
        private DueExtensionService $extensions,
        private SanctionService $sanctions,
        private FollowUps $followUps,
    ) {}

    /**
     * @param  array<string, int>  $stock  [peran => catalog_item_id]
     * @return bool false bila akun demo tidak ada, jadi transaksi contoh dilewati
     */
    public function run(array $stock): bool
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Data demo tidak boleh ditanam di production.');
        }

        $student = $this->account('siswa', RoleName::Student);
        $toolman = $this->account('toolman', RoleName::Toolman);

        if ($student === null || $toolman === null) {
            return false;
        }

        $now = CarbonImmutable::now();
        [$late, $damaged] = $this->at($now->subDays(3), fn (): array => [
            $this->lend($student, $toolman, self::LATE, 'praktik konfigurasi access point', $now->subDay()),
            $this->lend($student, $toolman, self::DAMAGED, 'praktik memasang konektor', $now->addDay()),
        ]);

        $this->at($now->subDays(2), function () use ($damaged, $toolman): void {
            $item = $this->takeBack($damaged, $toolman, InspectionResult::Damaged, ConditionStatus::Damaged, 'mata tang tidak menjepit');
            $this->followUps->forward(FollowUp::query()->where('borrowing_item_id', $item->id)->sole(), $toolman, $this->text('mohon ditindaklanjuti'));
        });

        // Sebelum pinjaman access point lewat tenggat.
        $extended = $this->at($now->subHours(26), function () use ($student, $toolman, $stock, $now): Borrowing {
            $this->lend($student, $toolman, self::NORMAL, 'praktik konfigurasi router', $now->addDays(2));
            $extended = $this->lend($student, $toolman, self::EXTENSION, 'praktik mengukur tegangan', $now->addHours(4));

            $this->consumables->request($student, $this->text('praktik memasang konektor'), [$this->stock($stock, self::REQUEST) => 20]);

            $cable = $this->consumables->request($student, $this->text('praktik membuat kabel jaringan'), [$this->stock($stock, self::REQUEST_LENGTH) => 12]);
            $this->consumables->approve($cable, $toolman, [$cable->items()->sole()->id => 12]);
            $this->consumables->handover($cable, $toolman, DemoStockSource::MARK);

            return $extended;
        });

        $this->at($now->subHours(12), fn () => $this->takeBack($late, $toolman, InspectionResult::Passed, ConditionStatus::Good, null));

        $this->at($now->subHour(), fn () => $this->extensions->request(
            $extended, $student, $now->addDay(), $this->text('praktik belum selesai'),
        ));

        // Siswa menekan Pinjam, jadi sanksinya mulai berjalan.
        $this->at($now->subMinutes(30), fn () => $this->sanctions->attempt($student));

        return true;
    }

    private function lend(User $student, User $toolman, string $role, string $purpose, CarbonImmutable $dueAt): Borrowing
    {
        $asset = Asset::query()->where('inventory_number', $this->assets->numberFor($role))->sole();
        $borrowing = $this->loans->request($student, $this->text($purpose), $dueAt, [$asset->catalog_item_id => 1], true);
        $borrowing = $this->loans->approve($borrowing, $toolman, [$borrowing->items()->sole()->id => $asset->id], $dueAt);

        return $this->loans->checkout($borrowing, $toolman, $this->text('diserahkan'));
    }

    private function takeBack(Borrowing $borrowing, User $toolman, InspectionResult $result, ConditionStatus $condition, ?string $notes): BorrowingItem
    {
        $item = $borrowing->items()->sole();
        $this->loans->receive($borrowing, $toolman, [$item->id]);

        return $this->loans->inspect($item, $toolman, $result, $condition, $notes === null ? null : $this->text($notes));
    }

    /** @param  array<string, int>  $stock */
    private function stock(array $stock, string $prefix): int
    {
        foreach ($stock as $role => $id) {
            if (str_starts_with($role, $prefix)) {
                return $id;
            }
        }

        throw new RuntimeException("Peran demo \"{$prefix}\" tidak ada di ".DemoStockSource::FILE.'.');
    }

    private function text(string $text): string
    {
        return DemoStockSource::MARK.': '.$text;
    }

    /** Menjalankan satu langkah seolah pada waktu itu, lalu mengembalikan jamnya. */
    private function at(CarbonImmutable $time, Closure $step): mixed
    {
        $before = Carbon::getTestNow();
        Carbon::setTestNow($time);

        try {
            return $step();
        } finally {
            Carbon::setTestNow($before);
        }
    }

    private function account(string $username, RoleName $role): ?User
    {
        return User::query()->where('username', $username)->active()
            ->whereRelation('role', 'name', $role->value)->first();
    }
}
