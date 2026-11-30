<?php

namespace App\Console\Commands;

use App\Enums\BorrowingItemStatus;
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
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DemoReset extends Command
{
    protected $signature = 'pikat:demo-reset {--force : Lewati pertanyaan konfirmasi}';

    protected $description = 'Hapus semua transaksi dan kembalikan aset demo ke kondisi awal';

    public function handle(DemoAssetSource $source, AuditLogger $audit): int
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

        DB::transaction(function () use ($source, $audit, $total): void {
            FollowUpMessage::query()->delete();
            FollowUp::query()->delete();
            DueExtension::query()->delete();
            BorrowingSanction::query()->delete();
            Inspection::query()->delete();
            Approval::query()->delete();
            BorrowingItem::query()->delete();
            Borrowing::query()->delete();
            $source->sync();
            $audit->record('demo.reset', 'borrowings', null, ['borrowings' => $total]);
        });

        $this->info("Selesai: {$total} transaksi dihapus, aset demo kembali ke kondisi awal.");

        return self::SUCCESS;
    }
}
