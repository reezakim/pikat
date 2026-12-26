<?php

use App\Enums\ConditionStatus;
use App\Enums\DamageCause;
use App\Enums\FollowUpStatus;
use App\Enums\InspectionResult;
use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Filament\Admin\Resources\FollowUpResource\Pages\ViewFollowUp;
use App\Filament\Admin\Widgets\AntreanPemeriksaan;
use App\Filament\Student\Pages\Pesan;
use App\Filament\Student\Pages\PinjamanSaya;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Borrowing;
use App\Models\BorrowingComponent;
use App\Models\CatalogItem;
use App\Models\FollowUp;
use App\Models\FollowUpPhoto;
use App\Models\User;
use App\Services\BorrowingWorkflow;
use App\Services\FollowUps;
use App\Services\HapusTransaksiDemo;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/** JPEG dengan lokasi GPS di EXIF: 6 derajat 54 menit LS. */
function jpegBerGps(): string
{
    ob_start();
    imagejpeg(imagecreatetruecolor(80, 60));
    $jpeg = ob_get_clean();

    $tiff = 'II*'."\0".pack('V', 8)
        .pack('v', 1).pack('vvVV', 0x8825, 4, 1, 26).pack('V', 0)
        .pack('v', 2).pack('vvV', 1, 2, 2)."S\0\0\0".pack('vvVV', 2, 5, 3, 56).pack('V', 0)
        .pack('V6', 6, 1, 54, 1, 0, 1);
    $payload = "Exif\0\0".$tiff;

    return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($payload) + 2).$payload.substr($jpeg, 2);
}

function exifDari(string $isi): array
{
    $aliran = fopen('php://temp', 'r+b');
    fwrite($aliran, $isi);
    rewind($aliran);

    return @exif_read_data($aliran) ?: [];
}

/** Foto kerusakan: masuk bersama laporannya, hanya untuk petugas. */
beforeEach(function () {
    Storage::fake('local');
    $this->flow = app(BorrowingWorkflow::class);
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->kaprog = User::factory()->role(RoleName::Kaprog)->create();
    $this->student = User::factory()->create();
    $jenis = CatalogItem::factory()->create(['name' => 'LAN Tester', 'kelengkapan' => [['nama' => 'Unit remote', 'jumlah' => 1]]]);
    $this->unit = Asset::factory()->for($jenis, 'catalogItem')->create();
    $this->foto = fn (int $jumlah = 1): array => array_map(fn (int $ke): UploadedFile => UploadedFile::fake()->image("rusak{$ke}.jpg", 80, 60), range(1, $jumlah));
    $this->berkas = fn (): array => Storage::disk('local')->allFiles('kerusakan');

    /** Unit sudah kembali. Kelengkapannya rusak atau lengkap. */
    $this->kembali = function (string $kelengkapan = 'damaged') use ($jenis): Borrowing {
        $pinjaman = $this->flow->request($this->student, 'Praktik', now()->addDay(), [$jenis->id => 1]);
        $this->flow->approve($pinjaman, $this->toolman, [$pinjaman->items()->sole()->id => $this->unit->id], now()->addDay());
        $this->flow->checkout($pinjaman, $this->toolman);
        $isi = BorrowingComponent::query()->pluck('id')->mapWithKeys(fn (int $id): array => [$id => ['status' => $kelengkapan, 'catatan' => 'Pin patah']])->all();

        return $this->flow->receive($pinjaman, $this->toolman, $pinjaman->items()->pluck('id')->all(), $isi);
    };
    $this->lapor = fn (Borrowing $pinjaman, array $foto): FollowUp => $this->flow
        ->reportDamage($pinjaman, $this->toolman, BorrowingComponent::query()->pluck('id')->all(), DamageCause::Usage, 'Pin patah.', null, $foto);
    $this->periksa = fn (Borrowing $pinjaman, array $foto, InspectionResult $hasil = InspectionResult::Damaged) => $this->flow
        ->inspect($pinjaman->items()->sole(), $this->toolman, $hasil, $hasil === InspectionResult::Damaged ? ConditionStatus::Damaged : ConditionStatus::Good, 'Port mati', $foto);
    $this->antrean = function () {
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->toolman);

        return Livewire::test(AntreanPemeriksaan::class);
    };
});

it('mengirim foto lewat jendela kelengkapan ke disk privat', function () {
    $pinjaman = ($this->kembali)();

    ($this->antrean)()->callAction(TestAction::make('kelengkapan')->table($pinjaman), [
        'components' => BorrowingComponent::query()->pluck('id')->all(), 'hasil' => 'rusak', 'cause' => 'usage', 'damage_notes' => 'Pin patah.', 'photos' => ($this->foto)(2),
    ])->assertHasNoFormErrors()->assertNotified('Dilaporkan ke Kaprog');

    $kasus = FollowUp::sole();
    expect($kasus->status)->toBe(FollowUpStatus::Forwarded)->and($kasus->photos)->toHaveCount(2)
        ->and(($this->berkas)())->toEqualCanonicalizing($kasus->photos->pluck('path')->all())
        ->and(getimagesizefromstring(Storage::disk('local')->get($kasus->photos[0]->path))['mime'])->toBe('image/jpeg')
        // Berkas sementara masih memuat metadata asli.
        ->and(Storage::disk('local')->allFiles('livewire-tmp'))->toBe([])
        ->and(AuditLog::firstWhere('action', 'followup.opened')->after_data)->toMatchArray(['photos' => 2])
        ->and(json_encode(AuditLog::all()))->not->toContain('kerusakan/');
});

it('mengirim foto lewat Periksa hanya bila hasilnya rusak', function (string $hasil, int $jumlah) {
    $pinjaman = ($this->kembali)('matched');

    ($this->antrean)()->mountAction(TestAction::make('periksa')->table($pinjaman))
        ->setActionData(['result' => 'damaged'])
        ->setActionData(['notes' => 'Port mati', 'photos' => ($this->foto)()])
        ->setActionData(['result' => $hasil])
        ->setActionData(['condition' => $hasil === 'damaged' ? 'damaged' : 'good'])
        ->callMountedAction()->assertHasNoFormErrors()->assertNotified('Pemeriksaan selesai');

    expect(FollowUpPhoto::count())->toBe($jumlah)->and(($this->berkas)())->toHaveCount($jumlah)
        ->and(Storage::disk('local')->allFiles('livewire-tmp'))->toBe([]);
})->with(['rusak' => ['damaged', 1], 'berubah menjadi layak' => ['passed', 0]]);

it('hanya membuka foto untuk petugas yang boleh membuka kasusnya', function () {
    ($this->periksa)(($this->kembali)('matched'), ($this->foto)());
    $kasus = FollowUp::sole();
    $url = $kasus->photos()->sole()->url();

    $this->get($url)->assertRedirect('/siswa/login');
    foreach ([$this->student, User::factory()->create(), User::factory()->role(RoleName::Toolman)->inactive()->create(), User::factory()->role(RoleName::Toolman)->create(['must_change_password' => true])] as $ditolak) {
        $this->actingAs($ditolak)->get($url)->assertForbidden();
    }

    // Kaprog baru melihatnya setelah kasusnya diteruskan.
    $this->actingAs($this->kaprog)->get($url)->assertForbidden();
    app(FollowUps::class)->forward($kasus, $this->toolman);

    foreach ([$this->kaprog, $this->toolman, User::factory()->role(RoleName::Admin)->create()] as $boleh) {
        $respons = $this->actingAs($boleh)->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        expect($respons->headers->get('Cache-Control'))->toContain('no-store');
    }

    // Alamat berkasnya langsung tidak bisa dibuka, juga oleh petugas.
    expect($this->get('/storage/'.$kasus->photos()->sole()->path)->status())->toBeIn([403, 404]);
});

it('menampilkan foto di Tindak lanjut dan tidak di layar siswa', function () {
    $kasus = ($this->lapor)(($this->kembali)(), ($this->foto)(2));
    app(FollowUps::class)->sendMessage($kasus, $this->kaprog, 'Temui saya');

    Filament::setCurrentPanel('admin');
    $this->actingAs($this->kaprog);
    $layar = Livewire::test(ViewFollowUp::class, ['record' => $kasus->id])->assertSee('Foto kerusakan 1 dari 2');
    $kasus->photos->each(fn (FollowUpPhoto $foto) => $layar->assertSeeHtml($foto->url()));

    Filament::setCurrentPanel('student');
    $this->actingAs($this->student);
    foreach ([PinjamanSaya::class, Pesan::class] as $halaman) {
        $siswa = Livewire::test($halaman);
        expect($siswa->html().json_encode($siswa->snapshot))->not->toContain('media/kerusakan')->not->toContain('Foto kerusakan')->not->toContain('kerusakan/');
    }
});

it('membuang lokasi GPS dari foto', function () {
    $isi = jpegBerGps();
    // Memastikan contohnya memang berlokasi, supaya tes ini tidak lulus kosong.
    expect(exifDari($isi))->toHaveKeys(['GPSLatitude', 'GPSLatitudeRef']);

    $kasus = ($this->lapor)(($this->kembali)(), [UploadedFile::fake()->createWithContent('lokasi.jpg', $isi)]);
    $hasil = Storage::disk('local')->get($kasus->photos()->sole()->path);

    expect($hasil)->not->toContain('Exif')->and(exifDari($hasil))->not->toHaveKey('GPSLatitude');
});

it('menolak foto keempat di layar dan di layanan tanpa menyisakan apa pun', function () {
    $pinjaman = ($this->kembali)();

    $layar = ($this->antrean)()->callAction(TestAction::make('kelengkapan')->table($pinjaman), [
        'components' => BorrowingComponent::query()->pluck('id')->all(), 'hasil' => 'rusak', 'cause' => 'usage', 'damage_notes' => 'Pin patah.', 'photos' => ($this->foto)(4),
    ]);
    expect($layar->errors()->all())->toContain('Paling banyak 3 foto, masing-masing maksimal 5 MB.');

    expect(fn () => ($this->lapor)($pinjaman, ($this->foto)(4)))->toThrow(WorkflowException::class, 'paling banyak 3')
        ->and(FollowUp::count())->toBe(0)->and(($this->berkas)())->toBe([])
        ->and(($this->lapor)($pinjaman, ($this->foto)(3))->photos()->count())->toBe(3);
});

it('tetap menerima laporan tanpa foto', function () {
    $kasus = ($this->lapor)(($this->kembali)(), []);

    expect($kasus->status)->toBe(FollowUpStatus::Forwarded)->and($kasus->photos()->count())->toBe(0);
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->kaprog);
    Livewire::test(ViewFollowUp::class, ['record' => $kasus->id])->assertOk()->assertDontSee('Foto kerusakan');
});

it('membuang berkas bila laporannya gagal disimpan', function (string $sebab) {
    $pinjaman = ($this->kembali)();
    $foto = ($this->foto)(2);

    if ($sebab === 'foto kedua rusak') {
        $foto[1] = UploadedFile::fake()->createWithContent('bukan.jpg', '<?php echo 1;');
    } else {
        // Gagal sesudah kedua foto tertulis, di langkah meneruskan ke Kaprog.
        FollowUp::updating(function () {
            expect(($this->berkas)())->toHaveCount(2);
            throw new RuntimeException('database putus');
        });
    }

    expect(fn () => ($this->lapor)($pinjaman, $foto))->toThrow($sebab === 'foto kedua rusak' ? WorkflowException::class : RuntimeException::class);
    expect(FollowUp::count())->toBe(0)->and(FollowUpPhoto::count())->toBe(0)->and(($this->berkas)())->toBe([])
        ->and($this->unit->fresh()->condition_status)->toBe(ConditionStatus::Good);
})->with(['foto kedua rusak', 'penerusan gagal']);

it('tidak menambah atau mengganti foto setelah laporan terkirim', function () {
    $pinjaman = ($this->kembali)();
    $kasus = ($this->lapor)($pinjaman, ($this->foto)());
    $awal = $kasus->photos()->pluck('path')->all();

    expect(fn () => ($this->lapor)($pinjaman, ($this->foto)(2)))->toThrow(WorkflowException::class)
        ->and(fn () => ($this->periksa)($pinjaman, ($this->foto)(2)))->toThrow(WorkflowException::class)
        ->and($kasus->photos()->pluck('path')->all())->toBe($awal)->and(($this->berkas)())->toBe($awal);
});

it('menghapus berkas bersama transaksinya, dan mempertahankannya bila penghapusan dibatalkan', function () {
    $pinjaman = ($this->kembali)();
    ($this->lapor)($pinjaman, ($this->foto)(2));
    $hapus = fn () => app(HapusTransaksiDemo::class)->hapus(collect([$pinjaman->id]));

    expect(fn () => DB::transaction(function () use ($hapus) {
        $hapus();
        throw new RuntimeException('batal');
    }))->toThrow(RuntimeException::class)->and(($this->berkas)())->toHaveCount(2);

    DB::transaction($hapus);
    expect(FollowUpPhoto::count())->toBe(0)->and(($this->berkas)())->toBe([]);
});

it('membatalkan migrasi dengan bersih, dan berhenti bila sudah ada foto', function () {
    $migrasi = require database_path('migrations/2026_12_26_000003_create_follow_up_photos_table.php');
    ($this->lapor)(($this->kembali)(), ($this->foto)());

    expect(fn () => $migrasi->down())->toThrow(RuntimeException::class, 'Ada 1 foto kerusakan');

    DB::table('follow_up_photos')->delete();
    $migrasi->down();
    expect(Schema::hasTable('follow_up_photos'))->toBeFalse();
    $migrasi->up();
    expect(Schema::hasTable('follow_up_photos'))->toBeTrue();
});
