<?php

namespace App\Console\Commands;

use App\Enums\BorrowingItemStatus;
use App\Enums\StockMovementType;
use App\Exceptions\WorkflowException;
use App\Models\Approval;
use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Models\BorrowingSanction;
use App\Models\CatalogItem;
use App\Models\DueExtension;
use App\Models\FollowUp;
use App\Models\FollowUpMessage;
use App\Models\Inspection;
use App\Services\AuditLogger;
use App\Services\DemoAssetSource;
use App\Services\DemoScenario;
use App\Services\DemoStockSource;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DemoReset extends Command
{
    protected $signature = 'pikat:demo-reset {--force : Lewati pertanyaan konfirmasi}';

    protected $description = 'Hapus transaksi demo dan kembalikan aset, stok, dan transaksi demo ke kondisi awal';

    public function handle(DemoAssetSource $source, DemoStockSource $stock, DemoScenario $scenario, AuditLogger $audit): int
    {
        if ($this->laravel->isProduction()) {
            $this->error('Ditolak: perintah ini tidak boleh dijalankan di production.');

            return self::FAILURE;
        }

        // Aset di luar data demo tidak punya kondisi awal yang diketahui, jadi jangan dihapus transaksinya.
        $foreignAssets = BorrowingItem::query()
            ->whereIn('item_status', [...BorrowingItemStatus::activeAllocations(), BorrowingItemStatus::FollowUp])
            ->whereHas('asset', fn ($asset) => $asset->whereNotIn('assets.id', $source->assets()->select('id')))
            ->with('asset')->get()->pluck('asset.inventory_number')->unique();

        if ($foreignAssets->isNotEmpty()) {
            $this->error('Ditolak: aset di luar data demo masih terlibat transaksi: '.$foreignAssets->implode(', ').'.');

            return self::FAILURE;
        }

        [$demo, $mixed] = $this->demoBorrowings($source, $stock);

        if ($mixed->isNotEmpty()) {
            $this->error('Ditolak: transaksi ini mencampur data demo dan data nyata: '.$mixed->implode(', ').'.');

            return self::FAILURE;
        }

        $total = $demo->count();

        if (! $this->option('force') && ! $this->confirm("Hapus {$total} transaksi demo dan kembalikan data demo? Transaksi atas aset dan stok nyata tidak disentuh.")) {
            $this->line('Dibatalkan.');

            return self::FAILURE;
        }

        try {
            [$withScenario, $retired] = DB::transaction(function () use ($source, $stock, $scenario, $audit, $demo): array {
                $this->deleteBorrowings($demo);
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
     * @return array{Collection<int, int>, Collection<int, string>} [id transaksi demo, nomor transaksi campuran]
     */
    private function demoBorrowings(DemoAssetSource $source, DemoStockSource $stock): array
    {
        $demoAssets = $source->assets()->select('id');
        // Pengajuan yang belum punya unit: hanya demo bila semua unit jenisnya demo.
        $demoKinds = CatalogItem::query()->whereHas('assets')
            ->whereDoesntHave('assets', fn (Builder $assets) => $assets->whereNotIn('assets.id', $source->assets()->select('id')));
        $demoItems = BorrowingItem::query()->where(fn (Builder $query) => $query
            ->whereIn('asset_id', $demoAssets)
            ->orWhere(fn (Builder $query) => $query->whereNull('asset_id')
                ->where(fn (Builder $query) => $query->whereIn('catalog_item_id', $demoKinds->select('id'))
                    ->orWhereIn('catalog_item_id', $stock->items()->select('id')))))
            ->pluck('borrowing_id', 'id');
        $others = BorrowingItem::query()->whereNotIn('id', $demoItems->keys())->distinct()->pluck('borrowing_id');
        $ids = $demoItems->values()->unique();

        return [
            $ids->diff($others)->values(),
            Borrowing::query()->whereKey($ids->intersect($others))->orderBy('id')->pluck('transaction_number'),
        ];
    }

    /** @param  Collection<int, int>  $ids */
    private function deleteBorrowings(Collection $ids): void
    {
        $items = BorrowingItem::query()->whereIn('borrowing_id', $ids)->pluck('id');
        $movements = DB::table('stock_movements')->where('type', StockMovementType::Handover->value)->whereIn('borrowing_item_id', $items);
        $balances = (clone $movements)->distinct()->pluck('catalog_item_id');

        // Serah-terima demo dibatalkan bersama transaksinya. Saldo stok nyata tidak ikut dihitung ulang.
        DB::statement('LOCK TABLE stock_balances IN SHARE ROW EXCLUSIVE MODE');
        $movements->delete();
        DB::table('stock_balances')->whereIn('catalog_item_id', $balances)->update(['quantity' => DB::raw('(SELECT COALESCE(SUM(gerak.quantity), 0)
            FROM stock_movements gerak WHERE gerak.catalog_item_id = stock_balances.catalog_item_id)')]);

        $cases = FollowUp::query()->whereIn('borrowing_item_id', $items)->pluck('id');
        FollowUpMessage::query()->whereIn('follow_up_id', $cases)->delete();
        FollowUp::query()->whereKey($cases)->delete();
        DueExtension::query()->whereIn('borrowing_id', $ids)->delete();
        BorrowingSanction::query()->whereIn('borrowing_id', $ids)->delete();
        Inspection::query()->whereIn('borrowing_item_id', $items)->delete();
        Approval::query()->whereIn('borrowing_id', $ids)->delete();
        BorrowingItem::query()->whereKey($items)->delete();
        Borrowing::query()->whereKey($ids)->delete();
    }
}
