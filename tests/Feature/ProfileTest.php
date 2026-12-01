<?php

use App\Enums\BorrowingItemStatus;
use App\Enums\BorrowingStatus;
use App\Enums\ConditionStatus;
use App\Enums\InspectionResult;
use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Filament\Admin\Resources\UserResource\Pages\ManageUsers;
use App\Filament\Admin\Resources\UserResource\Pages\ViewUser;
use App\Filament\Student\Pages\ProfilSaya;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AccountManager;
use App\Services\BorrowingWorkflow;
use App\Services\ImageProcessor;
use App\Services\StudentHistory;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/** JPEG dengan EXIF buatan: Orientation 6 dan satu teks penanda. */
function jpegBerExif(int $width, int $height, string $marker): string
{
    ob_start();
    imagejpeg(imagecreatetruecolor($width, $height));
    $jpeg = ob_get_clean();

    $text = $marker."\0";
    $tiff = 'II*'."\0".pack('V', 8).pack('v', 2)
        .pack('vvV', 0x010E, 2, strlen($text)).pack('V', 38)
        .pack('vvV', 0x0112, 3, 1).pack('vv', 6, 0)
        .pack('V', 0).$text;
    $payload = "Exif\0\0".$tiff;

    return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($payload) + 2).$payload.substr($jpeg, 2);
}

beforeEach(function () {
    Storage::fake('local');
    $this->accounts = app(AccountManager::class);
    $this->student = User::factory()->create(['class_name' => 'XI TKJ 1', 'username' => 'siswa1']);
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->kaprog = User::factory()->role(RoleName::Kaprog)->create();
    $this->admin = User::factory()->role(RoleName::Admin)->create();
    $this->foto = fn (): UploadedFile => UploadedFile::fake()->image('foto.jpg', 800, 600);

    $this->layarSiswa = function () {
        Filament::setCurrentPanel('student');
        $this->actingAs($this->student);

        return Livewire::test(ProfilSaya::class);
    };
});

it('mengizinkan siswa mengubah nama dan NIS sendiri', function () {
    ($this->layarSiswa)()->callAction('ubahProfil', ['name' => 'Nama Baru', 'student_number' => '0012345'])->assertHasNoFormErrors();

    expect($this->student->fresh())->name->toBe('Nama Baru')->student_number->toBe('0012345');

    $log = AuditLog::firstWhere('action', 'user.profile_updated');
    expect($log->after_data)->toMatchArray(['name' => 'Nama Baru', 'student_number' => '0012345', 'avatar_changed' => false]);
});

it('menolak NIS duplikat dengan pesan ramah, di layar dan di layanan', function () {
    User::factory()->create(['student_number' => '777']);

    $page = ($this->layarSiswa)()->callAction('ubahProfil', ['name' => 'A', 'student_number' => '777'])
        ->assertHasFormErrors(['student_number' => 'unique']);
    // Formulir ada di modal, jadi pesannya diperiksa dari galat validasi, bukan HTML halaman.
    expect($page->errors()->all())->toContain(AccountManager::NIS_TAKEN);

    expect(fn () => $this->accounts->updateProfile($this->student, ['student_number' => '777'], $this->student))
        ->toThrow(WorkflowException::class, AccountManager::NIS_TAKEN);
    expect($this->student->fresh()->student_number)->toBeNull();
});

it('menolak NIS yang bukan angka atau lebih dari 20 digit', function (string $nis) {
    expect(fn () => $this->accounts->updateProfile($this->student, ['student_number' => $nis], $this->student))
        ->toThrow(WorkflowException::class, AccountManager::NIS_FORMAT);
})->with(['12a', '12 3', "12\n3", str_repeat('1', 21)]);

it('mengabaikan role_id, is_active, username, dan class_name dari siswa', function () {
    $terlarang = ['role_id' => $this->admin->role_id, 'is_active' => false, 'username' => 'bajak', 'class_name' => 'XII'];

    $page = ($this->layarSiswa)()->mountAction('ubahProfil')->fillForm(['name' => 'Nama Baru']);
    foreach ($terlarang as $key => $value) {
        $page->set("mountedActions.0.data.{$key}", $value);
    }
    $page->callMountedAction()->assertHasNoFormErrors();

    $this->accounts->updateProfile($this->student, [...$terlarang, 'avatar_path' => '../../.env', 'password' => 'diganti-diam'], $this->student);

    $fresh = $this->student->fresh();
    expect($fresh)->name->toBe('Nama Baru')->is_active->toBeTrue()->username->toBe('siswa1')
        ->class_name->toBe('XI TKJ 1')->role_id->toBe($this->student->role_id)->avatar_path->toBeNull();
    expect(Hash::check('kata-sandi-tes', $fresh->password))->toBeTrue();
});

it('melarang mengubah profil orang lain lewat updateProfile', function () {
    expect(fn () => $this->accounts->updateProfile($this->student, ['name' => 'X'], User::factory()->create()))
        ->toThrow(AuthorizationException::class);
});

it('menolak berkas yang bukan gambar walau berekstensi jpg', function (string $isi) {
    $file = UploadedFile::fake()->createWithContent('foto.jpg', $isi);

    expect(fn () => $this->accounts->updateProfile($this->student, ['avatar' => $file], $this->student))
        ->toThrow(WorkflowException::class);
    expect($this->student->fresh()->avatar_path)->toBeNull()
        ->and(Storage::disk('local')->allFiles('avatars'))->toBe([]);
})->with([
    'php' => ['<?php system($_GET["c"]); ?>'],
    'svg' => ['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
    'jpeg rusak' => ["\xFF\xD8\xFF\xE0bukan gambar sungguhan"],
]);

it('membuang EXIF, memperbaiki orientasi, dan memperkecil foto', function () {
    $isi = jpegBerExif(1000, 600, 'RAHASIA-LOKASI');
    $asli = fopen('php://temp', 'r+b');
    fwrite($asli, $isi);
    rewind($asli);
    // Memastikan contohnya memang ber-EXIF, supaya tes ini tidak lulus kosong.
    expect(exif_read_data($asli))->toMatchArray(['Orientation' => 6, 'ImageDescription' => 'RAHASIA-LOKASI']);

    $hasil = app(ImageProcessor::class)->toJpeg(UploadedFile::fake()->createWithContent('foto.jpg', $isi), 512);
    $ukuran = getimagesizefromstring($hasil);

    expect($hasil)->not->toContain('RAHASIA-LOKASI')->not->toContain('Exif')
        ->and($ukuran['mime'])->toBe('image/jpeg')
        ->and([$ukuran[0], $ukuran[1]])->toBe([307, 512]);
});

it('menyimpan foto di disk privat dan menghapus foto lama saat diganti', function () {
    $this->accounts->updateProfile($this->student, ['avatar' => ($this->foto)()], $this->student);
    $lama = $this->student->fresh()->avatar_path;
    expect($lama)->toStartWith("avatars/{$this->student->id}-");
    Storage::disk('local')->assertExists($lama);

    $this->accounts->updateProfile($this->student, ['avatar' => ($this->foto)()], $this->student);
    Storage::disk('local')->assertMissing($lama);
    Storage::disk('local')->assertExists($this->student->fresh()->avatar_path);

    expect(json_encode(AuditLog::all()))->not->toContain('avatars');
});

it('membatasi siapa yang boleh membuka foto', function () {
    $this->accounts->updateProfile($this->student, ['avatar' => ($this->foto)()], $this->student);
    $url = route('media.avatar', $this->student);

    $this->get($url)->assertRedirect('/siswa/login');

    foreach ([$this->student, $this->toolman, $this->admin, $this->kaprog] as $boleh) {
        $this->actingAs($boleh)->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    }

    $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    $this->actingAs(User::factory()->role(RoleName::Toolman)->inactive()->create())->get($url)->assertForbidden();
    $this->actingAs($this->admin)->get(route('media.avatar', $this->kaprog))->assertNotFound();
});

it('mengizinkan Toolman mengoreksi siswa lewat layar, termasuk kata sandi tetapi bukan status arsip', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);

    Livewire::test(ManageUsers::class)
        ->callAction(TestAction::make('edit')->table($this->student), [
            'name' => 'Koreksi', 'class_name' => 'XI TKJ 2', 'student_number' => '123', 'password' => 'sandi-setel-ulang',
        ])
        ->assertHasNoFormErrors();

    $fresh = $this->student->fresh();
    expect($fresh)->name->toBe('Koreksi')->class_name->toBe('XI TKJ 2')->student_number->toBe('123')
        ->username->toBe('siswa1');
    expect($this->toolman->can('archive', $this->student))->toBeFalse();
    expect(Hash::check('sandi-setel-ulang', $fresh->password))->toBeTrue()
        ->and(json_encode(AuditLog::all()))->not->toContain('sandi-setel-ulang');
});

it('menolak Toolman menyentuh akun Admin, Toolman, dan Kaprog', function (RoleName $role) {
    $target = User::factory()->role($role)->create(['name' => 'Asli']);

    foreach ([['name' => 'X'], ['password' => 'sandi-setel-ulang'], ['class_name' => 'X'], ['avatar' => ($this->foto)()]] as $data) {
        expect(fn () => $this->accounts->update($target, $data, $this->toolman))->toThrow(AuthorizationException::class);
    }

    // Objek yang dipalsukan di memori tidak mengubah keputusan.
    $palsu = $target->fresh();
    $palsu->role_id = $this->student->role_id;
    $palsu->setRelation('role', $this->student->role);
    expect(fn () => $this->accounts->update($palsu, ['name' => 'X'], $this->toolman))->toThrow(AuthorizationException::class);

    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);
    Livewire::test(ManageUsers::class)->assertCanNotSeeTableRecords([$target]);
    expect($target->fresh())->name->toBe('Asli')->is_active->toBeTrue();
})->with([RoleName::Admin, RoleName::Toolman, RoleName::Kaprog]);

it('menolak Toolman menaikkan peran siswa dan mengabaikan nama pengguna', function () {
    expect(fn () => $this->accounts->update($this->student, ['role_id' => $this->admin->role_id], $this->toolman))
        ->toThrow(AuthorizationException::class);

    $this->accounts->update($this->student, ['username' => 'bajak', 'name' => 'Baru'], $this->toolman);
    expect($this->student->fresh())->username->toBe('siswa1')->name->toBe('Baru')->isStudent()->toBeTrue();
});

it('membatasi Kaprog hanya membaca akun siswa', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs($this->kaprog);

    Livewire::test(ManageUsers::class)
        ->assertCanSeeTableRecords([$this->student])
        ->assertCanNotSeeTableRecords([$this->admin])
        ->assertActionHidden('create')
        ->assertActionHidden(TestAction::make('edit')->table($this->student));
    $this->get("/admin/pengguna/{$this->student->id}/profil")->assertOk()->assertSee($this->student->name);

    expect(fn () => $this->accounts->update($this->student, ['name' => 'X'], $this->kaprog))->toThrow(AuthorizationException::class)
        ->and($this->kaprog->can('viewAvatar', $this->student))->toBeTrue()
        ->and($this->kaprog->can('view', $this->admin))->toBeFalse();
});

it('mewajibkan kelas untuk akun siswa', function () {
    $data = ['role_id' => $this->student->role_id, 'name' => 'Baru', 'username' => 'baru1', 'password' => 'kata-sandi-baru'];

    expect(fn () => $this->accounts->create($data, $this->toolman))->toThrow(WorkflowException::class, AccountManager::CLASS_REQUIRED);
    expect(fn () => $this->accounts->update($this->student, ['class_name' => ' '], $this->toolman))->toThrow(WorkflowException::class);
    expect($this->student->fresh()->class_name)->toBe('XI TKJ 1');
});

it('mengganti kata sandi sendiri hanya dengan kata sandi lama yang benar', function () {
    $baru = ['password' => 'sandi-baru-sekali', 'password_confirmation' => 'sandi-baru-sekali'];

    ($this->layarSiswa)()->callAction('gantiSandi', ['current_password' => 'salah', ...$baru])->assertNotified('Belum bisa diproses');
    expect(Hash::check('kata-sandi-tes', $this->student->fresh()->password))->toBeTrue();

    ($this->layarSiswa)()->callAction('gantiSandi', ['current_password' => 'kata-sandi-tes', 'password' => 'sandi-baru-sekali', 'password_confirmation' => 'beda-sama-sekali'])
        ->assertHasFormErrors(['password_confirmation']);

    ($this->layarSiswa)()->callAction('gantiSandi', ['current_password' => 'kata-sandi-tes', ...$baru])->assertHasNoFormErrors();
    expect(Hash::check('sandi-baru-sekali', $this->student->fresh()->password))->toBeTrue()
        ->and(json_encode(AuditLog::all()))->not->toContain('sandi-baru-sekali');
});

it('menghitung riwayat pinjam, terlambat, dan rusak dari data', function () {
    $flow = app(BorrowingWorkflow::class);
    $riwayat = app(StudentHistory::class);
    $unit = Asset::factory()->create();

    $ditolak = $flow->request($this->student, 'Praktik', now()->addHour(), [$unit->catalog_item_id => 1]);
    $flow->reject($ditolak, $this->toolman, 'Dipakai ujian');

    $pinjam = $flow->request($this->student, 'Praktik', now()->addHour(), [$unit->catalog_item_id => 1]);
    $item = $pinjam->items()->first();
    $flow->approve($pinjam, $this->toolman, [$item->id => $unit->id], now()->addHour());
    $flow->checkout($pinjam, $this->toolman);

    expect($riwayat->late($this->student)->count())->toBe(0);

    $this->travel(2)->hours();
    $flow->receive($pinjam, $this->toolman, [$item->id]);
    $flow->inspect($item, $this->toolman, InspectionResult::Damaged, ConditionStatus::Damaged, 'Engsel patah');

    expect($riwayat->borrowedCount($this->student))->toBe(1)
        ->and($riwayat->late($this->student)->count())->toBe(1)
        ->and($riwayat->damaged($this->student)->count())->toBe(1)
        ->and($riwayat->items($this->student)->total())->toBe(2)
        ->and($riwayat->late(User::factory()->create())->count())->toBe(0)
        ->and($pinjam->fresh()->status)->toBe(BorrowingStatus::FollowUp)
        ->and($item->fresh()->item_status)->toBe(BorrowingItemStatus::FollowUp);

    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);
    Livewire::test(ViewUser::class, ['record' => $this->student->id])
        ->assertSee(['XI TKJ 1', $unit->inventory_number, 'Engsel patah']);
    $this->get("/admin/pengguna/{$this->admin->id}/profil")->assertNotFound();
});

it('tidak menghitung terlambat bila diterima tepat waktu tetapi diperiksa belakangan', function () {
    $flow = app(BorrowingWorkflow::class);
    $unit = Asset::factory()->create();
    $pinjam = $flow->request($this->student, 'Praktik', now()->addHour(), [$unit->catalog_item_id => 1]);
    $item = $pinjam->items()->first();
    $flow->approve($pinjam, $this->toolman, [$item->id => $unit->id], now()->addHour());
    $flow->checkout($pinjam, $this->toolman);
    $flow->receive($pinjam, $this->toolman, [$item->id]);

    $this->travel(5)->hours();
    $flow->inspect($item, $this->toolman, InspectionResult::Passed, ConditionStatus::Good);

    expect(app(StudentHistory::class)->late($this->student)->count())->toBe(0);
});

it('menampilkan nama, kelas, dan foto siswa di Meja Toolman', function () {
    $this->accounts->updateProfile($this->student, ['avatar' => ($this->foto)()], $this->student);
    $unit = Asset::factory()->create();
    app(BorrowingWorkflow::class)->request($this->student, 'Praktik', now()->addHour(), [$unit->catalog_item_id => 1]);

    $this->actingAs($this->toolman)->get('/admin/meja')->assertOk()
        ->assertSee($this->student->name)->assertSee('XI TKJ 1')
        ->assertSee(route('media.avatar', $this->student), false);
});
