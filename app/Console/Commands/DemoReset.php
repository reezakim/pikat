<?php

namespace App\Console\Commands;

use App\Enums\BorrowingItemStatus;
use App\Exceptions\WorkflowException;
use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Models\CatalogItem;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\BersihkanDemo;
use App\Services\DemoAssetSource;
use App\Services\DemoScenario;
use App\Services\DemoStockSource;
use App\Services\HapusTransaksiDemo;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DemoReset extends Command
{
    protected $signature = 'pikat:demo-reset {--force : Lewati pertanyaan konfirmasi}';

    protected $description = 'Hapus transaksi demo dan kembalikan aset, stok, dan transaksi demo ke kondisi awal';

    public function handle(
        DemoAssetSource $source,
        DemoStockSource $stock,
        DemoScenario $scenario,
        AuditLogger $audit,
        HapusTransaksiDemo $remover,
        BersihkanDemo $cleaner,
    ): int {
        if ($this->laravel->isProduction()) {
            $this->error('Ditolak: perintah ini tidak boleh dijalankan di production.');

            return self::FAILURE;
        }

        // Ruang demo (P35) dihapus seluruhnya bersama transaksinya, apa pun barangnya.
        $rooms = $cleaner->kandidat(null);
        $skipped = User::query()->whereNotNull('demo_room_id')->pluck('id');

        // Aset di luar data demo tidak punya kondisi awal yang diketahui, jadi jangan dihapus transaksinya.
        $foreignAssets = BorrowingItem::query()
            ->whereIn('item_status', [...BorrowingItemStatus::activeAllocations(), BorrowingItemStatus::FollowUp])
            ->whereNotIn('borrower_id', $skipped)
            ->whereHas('asset', fn ($asset) => $asset->whereNotIn('assets.id', $source->assets()->select('id')))
            ->with('asset')->get()->pluck('asset.inventory_number')->unique();

        if ($foreignAssets->isNotEmpty()) {
            $this->error('Ditolak: aset di luar data demo masih terlibat transaksi: '.$foreignAssets->implode(', ').'.');

            return self::FAILURE;
        }

        [$demo, $mixed] = $this->demoBorrowings($source, $stock, $skipped);

        if ($mixed->isNotEmpty()) {
            $this->error('Ditolak: transaksi ini mencampur data demo dan data nyata: '.$mixed->implode(', ').'.');

            return self::FAILURE;
        }

        $total = $demo->count();

        if (! $this->option('force') && ! $this->confirm("Hapus {$total} transaksi demo dan {$rooms->count()} ruang demo, lalu kembalikan data demo? Transaksi atas aset dan stok nyata tidak disentuh.")) {
            $this->line('Dibatalkan.');

            return self::FAILURE;
        }

        try {
            [$withScenario, $retired] = DB::transaction(function () use ($source, $stock, $scenario, $audit, $demo, $remover, $cleaner, $rooms): array {
                $rooms->each(fn (int $id) => $cleaner->hapus($id, null));
                $remover->hapus($demo);
                $source->sync();
                $retired = $source->retireOld();
                $withScenario = $scenario->run($stock->sync());
                $audit->record('demo.reset', 'borrowings', null, ['borrowings' => $demo->count()]);

                return [$withScenario, $retired];
            });
        } catch (WorkflowException $exception) {
            $this->error('Skenario demo gagal dan semuanya dibatalkan: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Selesai: {$total} transaksi demo dihapus, aset, stok, dan transaksi demo kembali ke kondisi awal.");

        if ($retired > 0) {
            $this->line("{$retired} aset dari data demo lama diarsipkan.");
        }

        if (! $withScenario) {
            $this->warn('Transaksi contoh tidak dibuat: akun demo "siswa" atau "toolman" tidak ada atau tidak aktif.');
        }

        return self::SUCCESS;
    }

    /**
     * Transaksi demo adalah yang semua barangnya demo. Yang sama sekali bukan demo tidak disentuh.
     *
     * @param  Collection<int, int>  $skipped  akun yang transaksinya dihapus BersihkanDemo, jadi tidak dinilai di sini
     * @return array{Collection<int, int>, Collection<int, string>} [id transaksi demo, nomor transaksi campuran]
     */
    private function demoBorrowings(DemoAssetSource $source, DemoStockSource $stock, Collection $skipped): array
    {
        $own = Borrowing::query()->whereIn('user_id', $skipped)->select('id');
        $demoAssets = $source->assets()->select('id');
        // Pengajuan yang belum punya unit: hanya demo bila semua unit jenisnya demo.
        $demoKinds = CatalogItem::query()->whereHas('assets')
            ->whereDoesntHave('assets', fn (Builder $assets) => $assets->whereNotIn('assets.id', $source->assets()->select('id')));
        $demoItems = BorrowingItem::query()->whereNotIn('borrowing_id', $own)->where(fn (Builder $query) => $query
            ->whereIn('asset_id', $demoAssets)
            ->orWhere(fn (Builder $query) => $query->whereNull('asset_id')
                ->where(fn (Builder $query) => $query->whereIn('catalog_item_id', $demoKinds->select('id'))
                    ->orWhereIn('catalog_item_id', $stock->items()->select('id')))))
            ->pluck('borrowing_id', 'id');
        $others = BorrowingItem::query()->whereNotIn('borrowing_id', $own)->whereNotIn('id', $demoItems->keys())->distinct()->pluck('borrowing_id');
        $ids = $demoItems->values()->unique();

        return [
            $ids->diff($others)->values(),
            Borrowing::query()->whereKey($ids->intersect($others))->orderBy('id')->pluck('transaction_number'),
        ];
    }
}
