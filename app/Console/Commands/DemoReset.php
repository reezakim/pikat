<?php

namespace App\Console\Commands;

use App\Enums\BorrowingItemStatus;
use App\Enums\StockMovementType;
use App\Models\Approval;
use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Models\BorrowingSanction;
use App\Models\DueExtension;
use App\Models\FollowUp;
use App\Models\FollowUpMessage;
use App\Models\Inspection;
use App\Services\AuditLogger;
use App\Services\DemoAssetSource;
use App\Services\DemoStockSource;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DemoReset extends Command
{
    protected $signature = 'pikat:demo-reset {--force : Lewati pertanyaan konfirmasi}';

    protected $description = 'Hapus semua transaksi dan kembalikan aset dan stok demo ke kondisi awal';

    public function handle(DemoAssetSource $source, DemoStockSource $stock, AuditLogger $audit): int
    {
        if ($this->laravel->isProduction()) {
            $this->error('Ditolak: perintah ini tidak boleh dijalankan di production.');

            return self::FAILURE;
        }

        // Aset di luar data demo tidak punya kondisi awal yang diketahui, jadi jangan dihapus transaksinya.
        $foreignAssets = BorrowingItem::query()
            ->whereIn('item_status', [...BorrowingItemStatus::activeAllocations(), BorrowingItemStatus::FollowUp])
            ->whereHas('asset', fn ($asset) => $asset->whereNotIn('inventory_number', $source->inventoryNumbers()))
            ->with('asset')->get()->pluck('asset.inventory_number')->unique();

        if ($foreignAssets->isNotEmpty()) {
            $this->error('Ditolak: aset di luar data demo masih terlibat transaksi: '.$foreignAssets->implode(', ').'.');

            return self::FAILURE;
        }

        $total = Borrowing::count();

        if (! $this->option('force') && ! $this->confirm("Hapus {$total} transaksi dan kembalikan aset demo?")) {
            $this->line('Dibatalkan.');

            return self::FAILURE;
        }

        $withRequests = DB::transaction(function () use ($source, $stock, $audit, $total): bool {
            // Serah-terima dibatalkan bersama transaksinya. Stok awal, penambahan, dan koreksi bukan transaksi, jadi tetap.
            DB::statement('LOCK TABLE stock_balances IN SHARE ROW EXCLUSIVE MODE');
            DB::table('stock_movements')->where('type', StockMovementType::Handover->value)->delete();
            DB::statement('UPDATE stock_balances SET quantity = (SELECT COALESCE(SUM(gerak.quantity), 0)
                FROM stock_movements gerak WHERE gerak.catalog_item_id = stock_balances.catalog_item_id)');
            FollowUpMessage::query()->delete();
            FollowUp::query()->delete();
            DueExtension::query()->delete();
            BorrowingSanction::query()->delete();
            Inspection::query()->delete();
            Approval::query()->delete();
            BorrowingItem::query()->delete();
            Borrowing::query()->delete();
            $source->sync();
            $withRequests = $stock->sync();
            $audit->record('demo.reset', 'borrowings', null, ['borrowings' => $total]);

            return $withRequests;
        });

        $this->info("Selesai: {$total} transaksi dihapus, aset dan stok demo kembali ke kondisi awal.");

        if (! $withRequests) {
            $this->warn('Permintaan contoh tidak dibuat: akun demo "siswa" atau "toolman" tidak ada atau tidak aktif.');
        }

        return self::SUCCESS;
    }
}
