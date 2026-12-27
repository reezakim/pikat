<?php

use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Filament\Admin\Resources\AssetResource\Pages\ManageAssets;
use App\Filament\Admin\Resources\CatalogItemResource\Pages\KelolaFoto;
use App\Filament\Student\Pages\Katalog;
use App\Filament\Support\FotoBarang;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\CatalogItem;
use App\Models\Photo;
use App\Models\User;
use App\Services\AssetRegistry;
use App\Services\BorrowingWorkflow;
use App\Services\PhotoManager;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');
    $this->photos = app(PhotoManager::class);
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->kaprog = User::factory()->role(RoleName::Kaprog)->create();
    $this->student = User::factory()->create(['class_name' => 'XI TKJ 1']);
    $this->laptop = CatalogItem::factory()->create(['name' => 'Laptop ACER']);
    $this->router = CatalogItem::factory()->create(['name' => 'Router']);
    $this->units = Asset::factory()->count(3)->for($this->laptop, 'catalogItem')->create();
    $this->routerUnit = Asset::factory()->for($this->router, 'catalogItem')->create();
    $this->gambar = fn (string $nama = 'foto.jpg', int $lebar = 800, int $tinggi = 600): UploadedFile => UploadedFile::fake()->image($nama, $lebar, $tinggi);
    $this->fotoLaptop = fn (): Photo => $this->photos->addToModel($this->laptop, [($this->gambar)()], $this->toolman)[0];
    $this->layarAset = function (User $user) {
        Filament::setCurrentPanel('admin');
        $this->actingAs($user);

        return Livewire::test(ManageAssets::class);
    };
    $this->tampil = fn (Asset $asset): ?int => Asset::with(['photo', 'catalogItem.coverPhoto'])->find($asset->id)->displayPhoto()?->id;
});

it('menampilkan foto aset, lalu sampul model, lalu siluet alatnya', function () {
    $unit = $this->units[0];
    expect(($this->tampil)($unit))->toBeNull()
        ->and(FotoBarang::url(null, 'Laptop ACER'))->toStartWith('data:image/svg+xml')
        ->and(FotoBarang::url(null, 'Laptop ACER'))->not->toBe(FotoBarang::url(null, 'Router 750'))
        ->and(base64_decode(Str::after(FotoBarang::url(null, 'Lemari <b>'), 'base64,')))->toContain('Lemari')->not->toContain('<b>');

    $sampul = ($this->fotoLaptop)();
    expect(($this->tampil)($unit))->toBe($sampul->id);

    $sendiri = $this->photos->uploadForAsset($unit, ($this->gambar)(), $this->toolman);
    expect(($this->tampil)($unit))->toBe($sendiri->id)
        ->and(($this->tampil)($this->units[1]))->toBe($sampul->id);

    $this->photos->detachFromAssets([$unit->id], $this->toolman);
    expect(($this->tampil)($unit))->toBe($sampul->id);
});

it('memilih siluet dari nama tipe saja, dan menulis nama tipe yang belum punya siluet', function () {
    $isi = fn (CatalogItem|string $barang): string => base64_decode(Str::after(FotoBarang::url(null, $barang), 'base64,'));
    $bertipe = function (string $tipe, ?string $model = null) use ($isi): string {
        $jenis = CatalogItem::factory()->create([
            'type_id' => AssetType::resolve($this->laptop->category_id, $tipe)->id, 'model' => $model, 'manufacturer_id' => null, 'specification' => null,
        ]);

        return $isi($jenis);
    };

    // Model yang menyebut alat lain tidak ikut dicocokkan, dan tanda hubung nama turunan tidak ikut ditulis.
    expect($lemari = $bertipe('Lemari'))->toContain('>Lemari<')->not->toContain('>-<')
        ->and($bertipe('Lemari', 'Router 750'))->toBe($lemari)
        ->and($bertipe('Meja', 'Laptop'))->toBe($isi('Meja'))->not->toContain('<text')
        ->and($bertipe('Power Supply (PSU)'))->not->toContain('<text')
        ->and($bertipe('Power Supply CCTV'))->toContain('>Power<')->toContain('>Supply<')
        ->and($bertipe('ATA (Telephone Adapter)'))->toContain('>ATA<')->not->toContain('Telephone')
        ->and($isi('PC Rakitan'))->toBe($isi('PC Desktop'))
        ->and($isi('ONT'))->toBe($isi('Router'));

    $beda = array_map($isi, ['IP Camera', 'Kamera CCTV', 'Wire Stripper', 'Tang Crimping', 'Kursi', 'Keyboard', 'Mouse', 'Rak Server', 'IP Phone']);
    expect(array_unique($beda))->toHaveCount(9)->each->not->toContain('<text');
    // Jenis tanpa tipe memakai seluruh namanya.
    expect($isi($this->router))->toBe($isi('Router'));
});

it('menyimpan beberapa foto model sebagai JPEG kecil dan menandai satu sampul', function () {
    [$a, $b] = $this->photos->addToModel($this->laptop, [($this->gambar)('a.png', 2400, 1200), ($this->gambar)()], $this->toolman, 'Tampak depan');
    expect($this->laptop->fresh()->photo_id)->toBe($a->id)
        ->and($a->caption)->toBe('Tampak depan')->and($a->disk)->toBe('public');

    $ukuran = getimagesizefromstring(Storage::disk('public')->get($a->path));
    expect([$ukuran[0], $ukuran[1], $ukuran['mime']])->toBe([1200, 600, 'image/jpeg']);

    $this->photos->setCover($this->laptop, $b, $this->toolman);
    expect($this->laptop->fresh()->photo_id)->toBe($b->id);

    expect(fn () => $this->photos->setCover($this->router, $b, $this->toolman))->toThrow(WorkflowException::class);
    expect($this->router->fresh()->photo_id)->toBeNull();
});

it('memasang satu foto model ke banyak aset lewat aksi massal', function () {
    $foto = ($this->fotoLaptop)();

    ($this->layarAset)($this->toolman)
        ->selectTableRecords($this->units->pluck('id')->all())
        ->callAction(TestAction::make('pasangFoto')->table()->bulk(), ['photo_id' => $foto->id])
        ->assertHasNoFormErrors();
    expect(Asset::where('photo_id', $foto->id)->count())->toBe(3);

    ($this->layarAset)($this->toolman)
        ->selectTableRecords([$this->units[0]->id])
        ->callAction(TestAction::make('lepasFoto')->table()->bulk());
    expect(Asset::where('photo_id', $foto->id)->count())->toBe(2);
});

it('menolak aksi massal untuk aset beda model, di layar dan di layanan', function () {
    $foto = ($this->fotoLaptop)();
    $ids = [$this->units[0]->id, $this->routerUnit->id];

    ($this->layarAset)($this->toolman)
        ->selectTableRecords($ids)
        ->callAction(TestAction::make('pasangFoto')->table()->bulk(), ['photo_id' => $foto->id])
        ->assertNotified('Belum bisa diproses');

    expect(fn () => $this->photos->applyToAssets($ids, $foto, $this->toolman))->toThrow(WorkflowException::class, '2 barang berbeda');
    expect(fn () => $this->photos->applyToAssets([$this->routerUnit->id], $foto, $this->toolman))->toThrow(WorkflowException::class, 'bukan foto model');
    expect(Asset::whereNotNull('photo_id')->count())->toBe(0);
});

it('menolak berkas yang bukan gambar tanpa menyisakan apa pun', function () {
    $palsu = fn () => UploadedFile::fake()->createWithContent('foto.jpg', '<?php echo 1; ?>');

    expect(fn () => $this->photos->addToModel($this->laptop, [$palsu()], $this->toolman))->toThrow(WorkflowException::class, 'bukan foto');
    expect(fn () => $this->photos->uploadForAsset($this->units[0], $palsu(), $this->toolman))->toThrow(WorkflowException::class, 'bukan foto');
    expect(Photo::count())->toBe(0)->and(Storage::disk('public')->allFiles())->toBe([]);
});

it('menolak menghapus foto yang dipakai aset dan menyebut jumlahnya', function () {
    $foto = ($this->fotoLaptop)();
    $this->photos->applyToAssets($this->units->take(2)->pluck('id')->all(), $foto, $this->toolman);

    expect(fn () => $this->photos->delete($foto, $this->toolman))->toThrow(WorkflowException::class, 'Dipakai 2 aset');
    Storage::disk('public')->assertExists($foto->path);

    // Database ikut menolak, bukan hanya layanan.
    expect(fn () => DB::transaction(fn () => DB::table('photos')->delete($foto->id)))->toThrow(QueryException::class);

    $this->photos->detachFromAssets($this->units->pluck('id')->all(), $this->toolman);
    $this->photos->delete($foto, $this->toolman);
    expect(Photo::count())->toBe(0)->and($this->laptop->fresh()->photo_id)->toBeNull();
    Storage::disk('public')->assertMissing($foto->path);
});

it('mengelola foto lewat halaman foto model, hanya untuk model itu', function () {
    [$a, $b] = $this->photos->addToModel($this->laptop, [($this->gambar)(), ($this->gambar)()], $this->toolman);
    $lain = $this->photos->addToModel($this->router, [($this->gambar)()], $this->toolman)[0];
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    $page = Livewire::test(KelolaFoto::class, ['record' => $this->laptop->id])->assertSee($a->url())->assertDontSee($lain->url());
    $page->callAction(TestAction::make('jadikanSampul')->arguments(['foto' => $b->id]));
    expect($this->laptop->fresh()->photo_id)->toBe($b->id);

    $page->callAction(TestAction::make('hapus')->arguments(['foto' => $a->id]));
    expect(Photo::find($a->id))->toBeNull()->and(Photo::find($lain->id))->not->toBeNull();
});

it('memilih foto lewat formulir aset dan menolak foto model lain', function () {
    $foto = ($this->fotoLaptop)();
    $lain = $this->photos->addToModel($this->router, [($this->gambar)()], $this->toolman)[0];
    $unit = $this->units[0];

    ($this->layarAset)($this->toolman)
        ->callAction(TestAction::make('edit')->table($unit), ['pilihan_foto' => (string) $foto->id])
        ->assertHasNoFormErrors();
    expect($unit->fresh()->photo_id)->toBe($foto->id);

    ($this->layarAset)($this->toolman)
        ->callAction(TestAction::make('edit')->table($unit), ['pilihan_foto' => (string) $lain->id])
        ->assertHasFormErrors(['pilihan_foto']);
    expect(fn () => $this->photos->chooseForAsset($unit, $lain->id, $this->toolman))->toThrow(WorkflowException::class);

    ($this->layarAset)($this->toolman)
        ->callAction(TestAction::make('edit')->table($unit), ['pilihan_foto' => '0'])
        ->assertHasNoFormErrors();
    expect($unit->fresh()->photo_id)->toBeNull();
});

it('melepas foto model lama saat barang aset diganti, foto khusus tetap', function () {
    $registry = app(AssetRegistry::class);
    $this->photos->applyToAssets([$this->units[0]->id], ($this->fotoLaptop)(), $this->toolman);
    $sendiri = $this->photos->uploadForAsset($this->units[1], ($this->gambar)(), $this->toolman);

    foreach ([0, 1] as $i) {
        $registry->update($this->units[$i], ['catalog_item_id' => $this->router->id], $this->toolman);
    }

    expect($this->units[0]->fresh()->photo_id)->toBeNull()
        ->and($this->units[1]->fresh()->photo_id)->toBe($sendiri->id);
});

it('melarang siswa dan Kaprog mengunggah atau mengubah foto', function (RoleName $role) {
    $foto = ($this->fotoLaptop)();
    $actor = User::factory()->role($role)->create();
    $unit = $this->units[0];

    foreach ([
        fn () => $this->photos->addToModel($this->laptop, [($this->gambar)()], $actor),
        fn () => $this->photos->uploadForAsset($unit, ($this->gambar)(), $actor),
        fn () => $this->photos->setCover($this->laptop, $foto, $actor),
        fn () => $this->photos->delete($foto, $actor),
        fn () => $this->photos->applyToAssets([$unit->id], $foto, $actor),
        fn () => $this->photos->detachFromAssets([$unit->id], $actor),
        fn () => $this->photos->chooseForAsset($unit, $foto->id, $actor),
        fn () => app(AssetRegistry::class)->update($unit, ['pilihan_foto' => $foto->id], $actor),
    ] as $call) {
        expect($call)->toThrow(AuthorizationException::class);
    }

    expect(Photo::count())->toBe(1)->and($unit->fresh()->photo_id)->toBeNull();
    $halaman = $this->actingAs($actor)->get("/admin/katalog/{$this->laptop->id}/foto");
    $role === RoleName::Student ? $halaman->assertRedirect('/siswa') : $halaman->assertForbidden();
})->with([RoleName::Student, RoleName::Kaprog]);

it('menampilkan aset dan foto kepada Kaprog tanpa tombol ubah', function () {
    $foto = ($this->fotoLaptop)();

    ($this->layarAset)($this->kaprog)
        ->assertCanSeeTableRecords($this->units)
        ->assertSee($foto->url())
        ->assertActionHidden('create')
        ->assertActionHidden(TestAction::make('edit')->table($this->units[0]))
        ->assertActionHidden(TestAction::make('pasangFoto')->table()->bulk())
        ->assertActionHidden(TestAction::make('lepasFoto')->table()->bulk());

    expect($this->kaprog->can('view', $foto))->toBeTrue()->and($this->kaprog->can('update', $foto))->toBeFalse();
});

it('menampilkan foto model di Katalog dan foto unit di Pinjaman saya', function () {
    $sampul = ($this->fotoLaptop)();
    $unit = $this->units[0];
    $sendiri = $this->photos->uploadForAsset($unit, ($this->gambar)(), $this->toolman);

    Filament::setCurrentPanel('student');
    $this->actingAs($this->student);
    Livewire::test(Katalog::class)->assertSee($sampul->url())->assertDontSee($sendiri->url());

    $flow = app(BorrowingWorkflow::class);
    $pinjam = $flow->request($this->student, 'Praktik', now()->addHour(), [$this->laptop->id => 1]);
    $this->get('/siswa/pinjaman')->assertOk()->assertDontSee($sendiri->url());

    $flow->approve($pinjam, $this->toolman, [$pinjam->items()->first()->id => $unit->id], now()->addHour());
    $this->get('/siswa/pinjaman')->assertOk()->assertSee($sendiri->url());
});

it('mencakup disk foto barang di dalam folder yang dicadangkan', function () {
    expect(config('filesystems.disks.public.root'))->toContain('/app/public');

    foreach (['backup.sh', 'backup.ps1'] as $script) {
        expect(file_get_contents(base_path("scripts/{$script}")))->toContain('-C /var/www/html/storage app')->not->toContain('--exclude=app/public');
    }
});
