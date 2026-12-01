<?php

use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Filament\Admin\Resources\StockResource\Pages\ManageStock;
use App\Filament\Admin\Widgets\AntreanStokMenipis;
use App\Filament\Student\Pages\Katalog;
use App\Models\AuditLog;
use App\Models\Borrowing;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\DemoStockSource;
use App\Services\StockRegistry;
use App\Services\StockService;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->registry = app(StockRegistry::class);
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->kaprog = User::factory()->role(RoleName::Kaprog)->create();
    $this->kategori = Category::factory()->create(['name' => 'Kategori Tes']);
    $this->merek = Manufacturer::create(['name' => 'Merek Tes']);
    $this->isian = [
        'name' => 'Bahan Tes', 'manufacturer_id' => $this->merek->id, 'specification' => 'Tipe A', 'category_id' => $this->kategori->id,
        'unit' => 'bungkus', 'unit_note' => '@50  pcs', 'initial' => 7, 'low_stock_threshold' => 3, 'max_per_request' => 2,
    ];
    $this->kosong = fn () => expect(CatalogItem::count())->toBe(0)->and(StockBalance::count())->toBe(0)
        ->and(StockMovement::count())->toBe(0)->and(AuditLog::count())->toBe(0);
    $this->layar = function (?User $user = null) {
        Filament::setCurrentPanel('admin');
        $this->actingAs($user ?? $this->toolman);

        return Livewire::test(ManageStock::class);
    };
});

it('membuat katalog, saldo, dan stok awal lewat layar', function (RoleName $role) {
    $petugas = User::factory()->role($role)->create();
    ($this->layar)($petugas)->callAction('tambahJenis', $this->isian)->assertHasNoFormErrors()->assertNotified('Jenis bahan ditambahkan');

    expect(CatalogItem::sole())->name->toBe('Bahan Tes')->is_consumable->toBeTrue()->is_returnable->toBeFalse()->specification->toBe('Tipe A')
        ->manufacturer_id->toBe($this->merek->id)->category_id->toBe($this->kategori->id)->low_stock_threshold->toBe(3)->max_per_request->toBe(2)
        ->and(CatalogItem::sole()->tracking_mode->value)->toBe('quantity')
        ->and(StockBalance::sole())->quantity->toBe(7)->unit->toBe('bungkus')->unit_note->toBe('@50  pcs')
        ->and(StockMovement::sole())->quantity->toBe(7)->created_by->toBe($petugas->id)->source_reference->toBeNull()
        ->and(StockMovement::sole()->type->value)->toBe('initial')
        ->and(AuditLog::where('action', 'stock.item_created')->count())->toBe(1);
})->with([RoleName::Toolman, RoleName::Admin]);

it('menerima stok awal 0 dan isian opsional kosong', function () {
    $this->registry->create([
        ...$this->isian, 'manufacturer_id' => null, 'specification' => '', 'unit_note' => ' ', 'initial' => 0,
        'low_stock_threshold' => null, 'max_per_request' => '',
    ], $this->toolman);

    expect(CatalogItem::sole())->manufacturer_id->toBeNull()->specification->toBeNull()->low_stock_threshold->toBeNull()->max_per_request->toBeNull()
        ->and(StockBalance::sole())->quantity->toBe(0)->unit_note->toBeNull()
        ->and(StockMovement::count())->toBe(1);
});

it('gagal total bila salah satu langkahnya gagal', function (string $model) {
    $model::creating(fn () => throw new RuntimeException('gagal buatan'));

    expect(fn () => $this->registry->create($this->isian, $this->toolman))->toThrow(RuntimeException::class, 'gagal buatan');
    ($this->kosong)();
})->with([CatalogItem::class, StockBalance::class, StockMovement::class, AuditLog::class]);

it('menolak isian yang tidak sah', function (array $ubah) {
    expect(fn () => $this->registry->create([...$this->isian, ...$ubah], $this->toolman))->toThrow(WorkflowException::class);
    ($this->kosong)();
})->with([
    'nama kosong' => [['name' => ' ']],
    'satuan kosong' => [['unit' => '']],
    'kategori kosong' => [['category_id' => null]],
    'merek tidak ada' => [['manufacturer_id' => 999999]],
    'stok awal kosong' => [['initial' => null]],
    'stok awal negatif' => [['initial' => -1]],
    'stok awal pecahan' => [['initial' => '1.5']],
    'ambang negatif' => [['low_stock_threshold' => -1]],
    'maksimal 0' => [['max_per_request' => 0]],
]);

it('menolak isian tidak sah di layar', function () {
    ($this->layar)()->callAction('tambahJenis', [...$this->isian, 'name' => '', 'initial' => -1, 'max_per_request' => 1.5])
        ->assertHasFormErrors(['name', 'initial', 'max_per_request']);
    ($this->kosong)();
});

it('menolak jenis kembar dan kategori arsip', function () {
    $this->registry->create($this->isian, $this->toolman);
    expect(fn () => $this->registry->create($this->isian, $this->toolman))->toThrow(WorkflowException::class, 'sudah ada');

    $this->kategori->update(['is_active' => false]);
    expect(fn () => $this->registry->create([...$this->isian, 'name' => 'Lain'], $this->toolman))->toThrow(WorkflowException::class, 'kategori');
    expect(CatalogItem::count())->toBe(1);
});

it('mengubah informasi jenis tanpa bisa mengubah saldo', function () {
    $saldo = $this->registry->create($this->isian, $this->toolman);
    $ubah = [...$this->isian, 'name' => 'Nama Baru', 'unit' => 'pak', 'is_active' => false];
    unset($ubah['initial']);

    $this->registry->update($saldo, [...$ubah, 'quantity' => 999, 'initial' => 999, 'is_consumable' => false, 'tracking_mode' => 'individual'], $this->toolman);

    expect($saldo->fresh())->quantity->toBe(7)->unit->toBe('pak')
        ->and(CatalogItem::sole())->name->toBe('Nama Baru')->is_active->toBeFalse()->is_consumable->toBeTrue()
        ->and(StockMovement::count())->toBe(1);

    // Juga lewat layar dengan isian yang dipalsukan.
    $page = ($this->layar)()->mountAction(TestAction::make('ubahJenis')->table($saldo))->fillForm(['name' => 'Nama Layar']);
    foreach (['quantity' => 999, 'initial' => 999] as $kunci => $nilai) {
        $page->set("mountedActions.0.data.{$kunci}", $nilai);
    }
    $page->callMountedAction()->assertHasNoFormErrors();

    expect($saldo->fresh()->quantity)->toBe(7)->and(CatalogItem::sole()->name)->toBe('Nama Layar')
        ->and(StockMovement::count())->toBe(1)
        ->and(AuditLog::where('action', 'stock.item_updated')->count())->toBe(2);
});

it('menyembunyikan jenis nonaktif dari siswa tanpa menghapus riwayatnya', function () {
    $saldo = $this->registry->create($this->isian, $this->toolman);
    $this->registry->update($saldo, [...$this->isian, 'is_active' => false], $this->toolman);

    Filament::setCurrentPanel('student');
    $this->actingAs(User::factory()->create());
    Livewire::test(Katalog::class)->call('pilihTab', 'minta')->assertDontSee('Bahan Tes');
    ($this->layar)()->assertCanSeeTableRecords([$saldo]);
    expect(StockMovement::count())->toBe(1);
});

it('menolak Kaprog dan siswa menambah atau mengubah jenis', function () {
    $saldo = $this->registry->create($this->isian, $this->toolman);

    foreach ([$this->kaprog, User::factory()->create()] as $user) {
        expect(fn () => $this->registry->create([...$this->isian, 'name' => 'Lain'], $user))->toThrow(AuthorizationException::class)
            ->and(fn () => $this->registry->update($saldo, [...$this->isian, 'name' => 'Lain'], $user))->toThrow(AuthorizationException::class);
    }

    ($this->layar)($this->kaprog)
        ->assertActionHidden('tambahJenis')
        ->assertActionHidden(TestAction::make('ubahJenis')->table($saldo))
        ->call('mountAction', 'tambahJenis')->assertSet('mountedActions', [])->call('callMountedAction')
        ->call('mountAction', 'ubahJenis', [], ['table' => true, 'recordKey' => (string) $saldo->id])
        ->assertSet('mountedActions', [])->call('callMountedAction');
    expect(CatalogItem::sole()->name)->toBe('Bahan Tes');
});

it('tidak bisa menghapus jenis yang punya pergerakan', function () {
    $saldo = $this->registry->create($this->isian, $this->toolman);
    $admin = User::factory()->role(RoleName::Admin)->create();

    foreach ([$admin, $this->toolman, $this->kaprog] as $user) {
        expect($user->can('delete', $saldo))->toBeFalse()->and($user->can('delete', CatalogItem::sole()))->toBeFalse();
    }
    expect(fn () => DB::transaction(fn () => DB::table('catalog_items')->delete()))->toThrow(QueryException::class);

    // Tanpa saldo pun, pergerakannya tetap menahan.
    expect(fn () => DB::transaction(function () {
        DB::table('stock_balances')->delete();
        DB::table('catalog_items')->delete();
    }))->toThrow(QueryException::class, 'stock_movements');
    expect(CatalogItem::count())->toBe(1)->and(StockBalance::count())->toBe(1);
});

/** Keadaan setelah demo-reset, tanpa id dan waktu. */
function keadaanDemo(): array
{
    return [
        'jenis' => CatalogItem::query()->where('is_consumable', true)->with('stockBalance')->orderBy('id')->get()
            ->map(fn (CatalogItem $item) => [
                $item->id, $item->name, $item->specification, $item->is_active, $item->low_stock_threshold, $item->max_per_request,
                $item->stockBalance->quantity, $item->stockBalance->unit, $item->stockBalance->unit_note,
            ])->all(),
        'gerak' => StockMovement::query()->orderBy('id')->get()
            ->map(fn (StockMovement $gerak) => [$gerak->catalog_item_id, $gerak->type->value, $gerak->quantity, $gerak->source_reference, $gerak->note])->all(),
        'permintaan' => Borrowing::query()->with('items')->orderBy('id')->get()
            ->map(fn (Borrowing $borrowing) => [
                $borrowing->type->value, $borrowing->status->value, $borrowing->purpose, $borrowing->user_id,
                $borrowing->items->map(fn ($item) => [$item->catalog_item_id, $item->item_status->value, (int) $item->quantity_requested, $item->quantity_approved])->all(),
            ])->all(),
        'akun' => User::query()->count(),
        'kategori' => Category::query()->orderBy('id')->pluck('name')->all(),
    ];
}

it('memuat data uji yang bervariasi dan bertanda DATA DEMO', function () {
    $this->seed();
    expect(StockBalance::count())->toBe(0);
    $akun = User::count();

    $this->artisan('pikat:demo-reset --force')->assertSuccessful();

    expect(StockBalance::count())->toBe(6)->and(User::count())->toBe($akun)
        ->and(CatalogItem::where('is_consumable', true)->where('specification', 'not like', 'DATA DEMO.%')->count())->toBe(0)
        ->and(StockMovement::pluck('note')->unique()->all())->toBe(['DATA DEMO']);

    $siswa = User::firstWhere('username', 'siswa');
    foreach (Borrowing::all() as $permintaan) {
        expect($permintaan->purpose)->toStartWith('DATA DEMO')->and($permintaan->user_id)->toBe($siswa->id);
    }
    expect(Borrowing::where('type', 'request')->orderBy('id')->pluck('status')->map->value->all())->toBe(['pending_approval', 'completed'])
        ->and(StockMovement::where('type', 'handover')->sole()->quantity)->toBe(-1);

    foreach (StockBalance::all() as $saldo) {
        expect($saldo->quantity)->toBe((int) StockMovement::where('catalog_item_id', $saldo->catalog_item_id)->sum('quantity'));
    }

    Filament::setCurrentPanel('admin');
    $this->actingAs(User::firstWhere('username', 'toolman'));
    Livewire::test(AntreanStokMenipis::class)->assertSee('Stok menipis (2)')->assertSee(['Kabel Consol USB', 'Menipis', 'Kabel FO LC to LC 10 meter', 'Habis']);

    Filament::setCurrentPanel('student');
    $this->actingAs($siswa);
    Livewire::test(Katalog::class)->call('pilihTab', 'minta')
        ->assertSee(['Kabel UTP BELDEN', 'Connector RJ45 Commscope', 'Protection Sleeve', 'Connector BNC', 'Kabel FO LC to LC 10 meter', 'Kabel Consol USB'])
        ->assertSee(['Habis', 'Tersedia 10 bungkus (isi 50 pcs)', 'Tersedia 1 rol (panjang 305 meter)']);
});

it('menghasilkan keadaan yang sama di dua kali jalan, juga setelah datanya diubah', function () {
    $this->seed();
    $this->artisan('pikat:demo-reset --force')->assertSuccessful();
    $pertama = keadaanDemo();

    $this->artisan('pikat:demo-reset --force')->assertSuccessful();
    expect(keadaanDemo())->toBe($pertama);

    // Dipakai lewat layanan seperti saat demo.
    $toolman = User::firstWhere('username', 'toolman');
    $saldo = StockBalance::whereRelation('catalogItem', 'name', 'Kabel UTP BELDEN')->sole();
    app(StockService::class)->add($saldo, $toolman, 20);
    $this->registry->update($saldo, ['name' => 'Diganti', 'category_id' => $this->kategori->id, 'unit' => 'pcs', 'is_active' => false], $toolman);

    $this->artisan('pikat:demo-reset --force')->assertSuccessful();
    expect(keadaanDemo())->toBe($pertama);
});

it('tidak menyentuh jenis bahan di luar data demo', function () {
    $saldo = $this->registry->create($this->isian, $this->toolman);
    $sebelum = [CatalogItem::sole()->getAttributes(), $saldo->fresh()->only(['quantity', 'unit', 'unit_note'])];

    $this->artisan('pikat:demo-reset --force')->expectsOutputToContain('akun demo')->assertSuccessful();

    expect([CatalogItem::find($saldo->catalog_item_id)->getAttributes(), $saldo->fresh()->only(['quantity', 'unit', 'unit_note'])])->toBe($sebelum)
        ->and(Borrowing::count())->toBe(0)->and(StockBalance::count())->toBe(7);
});

it('menolak demo-reset dan data uji di production, dari jalur mana pun', function () {
    $this->app['env'] = 'production';

    $this->artisan('pikat:demo-reset --force')->assertFailed();
    expect(fn () => app(DemoStockSource::class)->sync())->toThrow(RuntimeException::class, 'production');
    ($this->kosong)();
    expect(Borrowing::count())->toBe(0);
});
