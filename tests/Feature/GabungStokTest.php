<?php

use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Filament\Admin\Resources\StockResource\Pages\ManageStock;
use App\Models\AuditLog;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\ConsumableWorkflow;
use App\Services\StockRegistry;
use App\Services\StockService;
use App\Services\StudentAccess;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->student = User::factory()->create();
    $this->stock = app(StockService::class);
    $this->minta = app(ConsumableWorkflow::class);
    $kategori = Category::factory()->create();

    $this->bahan = function (string $nama, int $jumlah, string $satuan, ?string $spesifikasi = null) use ($kategori): StockBalance {
        $saldo = app(StockRegistry::class)->create([
            'name' => $nama, 'unit' => $satuan, 'category_id' => $kategori->id, 'initial' => $jumlah, 'specification' => $spesifikasi,
        ], $this->toolman);
        app(StudentAccess::class)->set([$saldo->catalog_item_id], true, $this->toolman);

        return $saldo;
    };
    $this->rol = ($this->bahan)('Kabel UTP', 2, 'rol', 'Belden');
    $this->meter = ($this->bahan)('Kabel UTP', 100, 'meter');
    $this->gabung = fn (int $isi = 305, int $dilihat = 2, ?StockBalance $tujuan = null): StockBalance => $this->stock
        ->merge($this->rol, ($tujuan ?? $this->meter)->catalog_item_id, $isi, $dilihat, $this->toolman);

    // Saldo selalu sama dengan jumlah pergerakannya.
    $this->cocok = function (): void {
        foreach (StockBalance::all() as $saldo) {
            expect($saldo->quantity)->toBe((int) StockMovement::where('catalog_item_id', $saldo->catalog_item_id)->sum('quantity'));
        }
    };
    $this->utuh = function (): void {
        expect($this->rol->fresh()->quantity)->toBe(2)->and($this->meter->fresh()->quantity)->toBe(100)
            ->and($this->rol->catalogItem->fresh()->is_active)->toBeTrue()
            ->and(StockMovement::count())->toBe(2)->and(AuditLog::where('action', 'stock.merged')->count())->toBe(0);
    };
});

it('memindahkan 2 rol x 305 menjadi 610 meter dan mengarsipkan jenis asal', function () {
    $riwayat = StockMovement::orderBy('id')->get()->toJson();

    ($this->gabung)();

    expect($this->rol->fresh()->quantity)->toBe(0)->and($this->meter->fresh()->quantity)->toBe(710)
        ->and($this->rol->catalogItem->fresh()->is_active)->toBeFalse()
        ->and(StockMovement::orderBy('id')->limit(2)->get()->toJson())->toBe($riwayat);

    [$keluar, $masuk] = StockMovement::orderBy('id')->skip(2)->take(2)->get()->all();
    $catatan = 'Gabung Kabel UTP (Belden) ke Kabel UTP: 2 rol x 305 meter = 610 meter';
    expect($keluar)->quantity->toBe(-2)->note->toBe($catatan)->created_by->toBe($this->toolman->id)
        ->and($keluar->type->value)->toBe('correction')
        ->and($masuk)->quantity->toBe(610)->note->toBe($catatan)
        ->and($masuk->type->value)->toBe('add')
        ->and(AuditLog::where('action', 'stock.merged')->sole()->after_data)->toMatchArray(['from' => 0, 'to' => 710, 'contents' => 305]);
    ($this->cocok)();
});

it('tidak membuat pergerakan bila saldo asal 0, tetapi tetap mengarsipkannya', function () {
    $habis = ($this->bahan)('Kabel lama', 0, 'rol');
    $jumlah = StockMovement::count();

    $this->stock->merge($habis, $this->meter->catalog_item_id, 305, 0, $this->toolman);

    expect(StockMovement::count())->toBe($jumlah)->and($habis->catalogItem->fresh()->is_active)->toBeFalse()
        ->and($this->meter->fresh()->quantity)->toBe(100)
        ->and(fn () => $this->stock->merge($habis, $this->meter->catalog_item_id, 305, 0, $this->toolman))->toThrow(WorkflowException::class, 'sudah diarsipkan');
});

it('menolak penggabungan yang tidak sah secara utuh', function () {
    $pinjaman = CatalogItem::factory()->create();

    expect(fn () => ($this->gabung)(tujuan: $this->rol))->toThrow(WorkflowException::class, 'harus berbeda')
        ->and(fn () => ($this->gabung)(isi: 0))->toThrow(WorkflowException::class, 'bilangan bulat mulai dari 1')
        ->and(fn () => ($this->gabung)(dilihat: 3))->toThrow(WorkflowException::class, 'Saldo baru saja berubah')
        ->and(fn () => ($this->gabung)(isi: StockService::MAX))->toThrow(WorkflowException::class, 'melebihi batas')
        ->and(fn () => $this->stock->merge($this->rol, $pinjaman->id, 305, 2, $this->toolman))->toThrow(WorkflowException::class, 'habis pakai')
        ->and(fn () => $this->stock->merge($this->rol, $this->meter->catalog_item_id, 305, 2, $this->student))->toThrow(AuthorizationException::class);
    ($this->utuh)();

    $this->meter->catalogItem->update(['is_active' => false]);
    expect(fn () => ($this->gabung)())->toThrow(WorkflowException::class, 'masih aktif');
    ($this->utuh)();
});

it('menolak selama jenis asal punya permintaan yang belum selesai', function () {
    $permintaan = $this->minta->request($this->student, 'x', [$this->rol->catalog_item_id => 1]);
    expect(fn () => ($this->gabung)())->toThrow(WorkflowException::class, '1 permintaan yang belum selesai');
    ($this->utuh)();

    $this->minta->approve($permintaan, $this->toolman, [$permintaan->items()->sole()->id => 1]);
    expect(fn () => ($this->gabung)())->toThrow(WorkflowException::class, 'belum selesai');
    ($this->utuh)();

    $this->minta->handover($permintaan, $this->toolman);
    ($this->gabung)(dilihat: 1);
    expect($this->meter->fresh()->quantity)->toBe(405);
    ($this->cocok)();
});

it('mengurangi 12 meter setelah permintaan 12 meter diserahkan', function () {
    $permintaan = $this->minta->request($this->student, 'x', [$this->meter->catalog_item_id => 12]);
    $this->minta->approve($permintaan, $this->toolman, [$permintaan->items()->sole()->id => 12]);
    expect($this->meter->fresh()->quantity)->toBe(100);

    $this->minta->handover($permintaan, $this->toolman);
    expect($this->meter->fresh()->quantity)->toBe(88);
    ($this->cocok)();
});

it('menggabungkan dari menu Stok dengan hasil hitungnya', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);
    $aksi = TestAction::make('gabungStok')->table($this->rol);

    Livewire::test(ManageStock::class)->mountAction($aksi)
        ->setActionData(['target' => $this->meter->catalog_item_id, 'contents' => 305])
        ->assertMountedActionModalSee(['2 rol x 305 meter = 610 meter', 'dari 100 menjadi 710 meter'])
        ->callMountedAction()->assertHasNoFormErrors();
    expect($this->meter->fresh()->quantity)->toBe(710);

    Livewire::test(ManageStock::class)->assertActionHidden($aksi)
        ->callAction(TestAction::make('gabungStok')->table($this->meter), ['target' => null, 'contents' => 1.5])
        ->assertHasFormErrors(['target', 'contents']);
});

it('menghitung tambahan stok per kemasan dan mencatat hitungannya', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);
    $aksi = TestAction::make('tambahStok')->table($this->meter);

    Livewire::test(ManageStock::class)->mountAction($aksi)
        ->setActionData(['packages' => 2, 'contents' => 305, 'quantity' => 610, 'note' => 'Beli baru'])
        ->callMountedAction()->assertHasNoFormErrors();
    expect($this->meter->fresh()->quantity)->toBe(710)
        ->and(StockMovement::latest('id')->first())->quantity->toBe(610)->note->toBe('2 x 305 meter. Beli baru');

    // Jumlah kiriman tidak dipakai bila kemasannya diisi.
    Livewire::test(ManageStock::class)->callAction($aksi, ['packages' => 1, 'contents' => 10, 'quantity' => 999]);
    expect($this->meter->fresh()->quantity)->toBe(720);

    Livewire::test(ManageStock::class)->callAction($aksi, ['packages' => 2, 'quantity' => 5])->assertHasFormErrors(['contents']);
    Livewire::test(ManageStock::class)->callAction($aksi, ['quantity' => 5])->assertHasNoFormErrors();
    expect($this->meter->fresh()->quantity)->toBe(725);
    ($this->cocok)();
});
