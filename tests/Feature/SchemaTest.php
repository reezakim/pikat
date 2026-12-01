<?php

use App\Enums\ConditionStatus;
use App\Enums\OperationalStatus;
use App\Models\Asset;
use App\Models\Borrowing;
use App\Models\CatalogItem;
use App\Models\User;
use App\Services\DemoAssetSource;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('menolak Inventory Number duplikat', function () {
    Asset::factory()->create(['inventory_number' => 'PIKAT-X-1']);
    Asset::factory()->create(['inventory_number' => 'PIKAT-X-1']);
})->throws(UniqueConstraintViolationException::class);

it('memisahkan kondisi fisik dan status operasional', function () {
    expect(Schema::hasColumns('assets', ['condition_status', 'operational_status']))->toBeTrue();

    $asset = Asset::factory()->create([
        'condition_status' => ConditionStatus::Good,
        'operational_status' => OperationalStatus::PermanentPlacement,
    ])->fresh();

    expect($asset->condition_status)->toBe(ConditionStatus::Good)
        ->and($asset->operational_status)->toBe(OperationalStatus::PermanentPlacement);
});

it('memasang partial unique index alokasi aset di database', function () {
    $asset = Asset::factory()->create();
    $insert = function (string $status) use ($asset) {
        $borrowing = Borrowing::create([
            'transaction_number' => fake()->unique()->uuid(), 'user_id' => User::factory()->create()->id,
            'purpose' => 'tes', 'requested_at' => now(), 'requested_due_at' => now()->addDay(), 'status' => 'approved',
        ]);
        DB::table('borrowing_items')->insert([
            'borrowing_id' => $borrowing->id, 'catalog_item_id' => $asset->catalog_item_id, 'asset_id' => $asset->id,
            'tracking_mode_snapshot' => 'individual', 'item_status' => $status, 'borrower_id' => $borrowing->user_id,
        ]);
    };

    // Riwayat selesai boleh banyak.
    $insert('completed');
    $insert('follow_up');
    $insert('issued');

    foreach (['issued', 'approved', 'return_received', 'inspection_pending'] as $status) {
        expect(fn () => DB::transaction(fn () => $insert($status)))->toThrow(UniqueConstraintViolationException::class);
    }
});

it('mewajibkan unit terisi mulai disetujui', function () {
    $borrowing = Borrowing::create([
        'transaction_number' => 'T-1', 'user_id' => User::factory()->create()->id, 'purpose' => 'tes',
        'requested_at' => now(), 'requested_due_at' => now()->addDay(), 'status' => 'approved',
    ]);
    DB::table('borrowing_items')->insert([
        'borrowing_id' => $borrowing->id, 'catalog_item_id' => CatalogItem::factory()->create()->id,
        'tracking_mode_snapshot' => 'individual', 'item_status' => 'approved', 'borrower_id' => $borrowing->user_id,
    ]);
})->throws(QueryException::class, 'borrowing_items_asset_required_check');

it('memuat 22 aset demo persis seperti CSV dengan serial kosong, dan aman diulang', function () {
    $this->seed(DatabaseSeeder::class);
    app(DemoAssetSource::class)->sync();

    expect(Asset::count())->toBe(22)
        ->and(Asset::whereNotNull('serial_number')->count())->toBe(0)
        ->and(User::count())->toBe(4)
        ->and(Asset::firstWhere('inventory_number', 'DEMO-021')->condition_status)->toBe(ConditionStatus::Damaged)
        ->and(Asset::firstWhere('inventory_number', 'DEMO-003')->acquired_period)->toBe('Feb 2026')
        ->and(Asset::firstWhere('inventory_number', 'DEMO-001')->notes)->toStartWith('DATA DEMO. Kondisi belum')
        ->and(Asset::where('needs_verification', true)->count())->toBe(6)
        ->and(Asset::whereNotNull('source_unit')->count())->toBe(0);
});

it('menolak kata sandi demo yang lemah', function () {
    config(['pikat.seed_passwords.admin' => 'admin']);
    $this->seed(DatabaseSeeder::class);
})->throws(RuntimeException::class);
