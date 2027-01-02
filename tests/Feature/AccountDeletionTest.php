<?php

use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Filament\Admin\Resources\UserResource;
use App\Filament\Admin\Resources\UserResource\Pages\ManageUsers;
use App\Filament\Admin\Resources\UserResource\Pages\ViewUser;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AccountManager;
use App\Services\BorrowingWorkflow;
use App\Services\MeaningfulHistory;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/** Satu catatan yang merujuk $akun hanya lewat kolom tersebut. Transaksinya milik siswa lain. */
function riwayatAkun(string $kolom, User $akun): void
{
    $siswa = User::factory()->create();
    $unit = Asset::factory()->create();
    $pinjam = app(BorrowingWorkflow::class)->request($siswa, 'Praktik', now()->addDay(), [$unit->catalog_item_id => 1]);
    $item = $pinjam->items()->first();

    $transaksi = fn (array $isi): int => DB::table('borrowings')->insertGetId([
        'transaction_number' => fake()->unique()->uuid(), 'user_id' => $siswa->id, 'purpose' => 'tes',
        'requested_at' => now(), 'requested_due_at' => now()->addDay(), 'status' => 'rejected', ...$isi,
    ]);
    $periksa = fn (array $isi) => DB::table('inspections')->insert(['borrowing_item_id' => $item->id, 'inspection_type' => 'checkout', ...$isi]);
    $sanksi = fn (array $isi) => DB::table('borrowing_sanctions')->insert([
        'user_id' => $siswa->id, 'borrowing_id' => $pinjam->id, 'reason' => 'late', 'triggered_at' => now(), ...$isi,
    ]);
    $tambah = fn (array $isi) => DB::table('due_extensions')->insert([
        'borrowing_id' => $pinjam->id, 'requested_by' => $siswa->id, 'previous_due_at' => now(),
        'requested_due_at' => now()->addHour(), 'reason' => 'tes', 'status' => 'pending', ...$isi,
    ]);
    $kasus = fn (array $isi): int => DB::table('follow_ups')->insertGetId([
        'borrowing_item_id' => $item->id, 'asset_id' => $unit->id, 'student_id' => $siswa->id, 'status' => 'open',
        'damage_notes' => 'tes', 'return_condition' => 'damaged', ...$isi,
    ]);

    match ($kolom) {
        'borrowings.user_id' => $transaksi(['user_id' => $akun->id]),
        'borrowings.approved_by' => $transaksi(['approved_by' => $akun->id]),
        // Foreign key komposit: item selalu milik peminjam transaksinya.
        'borrowing_items.borrower_id' => DB::table('borrowing_items')->insert([
            'borrowing_id' => $transaksi(['user_id' => $akun->id]), 'borrower_id' => $akun->id,
            'catalog_item_id' => $unit->catalog_item_id, 'tracking_mode_snapshot' => 'individual', 'item_status' => 'rejected',
        ]),
        'borrowing_components.resolved_by' => DB::table('borrowing_components')->insert([
            'borrowing_item_id' => $item->id, 'component_name_snapshot' => 'Adaptor', 'required_quantity' => 1, 'issued_quantity' => 1,
            'returned_quantity' => 1, 'verification_status' => 'matched', 'resolved_by' => $akun->id, 'resolved_at' => now(),
        ]),
        'approvals.reviewer_id' => DB::table('approvals')->insert([
            'borrowing_id' => $pinjam->id, 'reviewer_id' => $akun->id, 'decision' => 'approved', 'decided_at' => now(),
        ]),
        'inspections.received_by' => $periksa(['received_by' => $akun->id]),
        'inspections.inspected_by' => $periksa(['inspected_by' => $akun->id]),
        'audit_logs.user_id' => DB::table('audit_logs')->insert([
            'user_id' => $akun->id, 'action' => 'tes', 'subject_type' => 'tes', 'created_at' => now(),
        ]),
        'photos.uploaded_by' => DB::table('photos')->insert(['disk' => 'public', 'path' => fake()->unique()->uuid(), 'uploaded_by' => $akun->id]),
        'borrowing_sanctions.user_id' => $sanksi(['user_id' => $akun->id]),
        'borrowing_sanctions.released_by' => $sanksi(['released_by' => $akun->id, 'released_at' => now(), 'release_reason' => 'tes']),
        'due_extensions.requested_by' => $tambah(['requested_by' => $akun->id]),
        'due_extensions.decided_by' => $tambah(['status' => 'rejected', 'decided_by' => $akun->id, 'decided_at' => now()]),
        'follow_ups.student_id' => $kasus(['student_id' => $akun->id]),
        'follow_ups.forwarded_by' => $kasus(['forwarded_by' => $akun->id]),
        'follow_ups.resolved_by' => $kasus(['resolved_by' => $akun->id]),
        'follow_up_messages.sender_id' => DB::table('follow_up_messages')->insert([
            'follow_up_id' => $kasus([]), 'sender_id' => $akun->id, 'body' => 'tes', 'created_at' => now(),
        ]),
        'stock_movements.created_by' => DB::table('stock_movements')->insert([
            'catalog_item_id' => $unit->catalog_item_id, 'type' => 'add', 'quantity' => 1, 'created_by' => $akun->id, 'created_at' => now(),
        ]),
    };
}

/** @return list<string> */
function kolomRujukan(): array
{
    return rujukanTerdaftar(...array_values(MeaningfulHistory::ACCOUNT));
}

/** @return list<string> */
function rujukanTerdaftar(array ...$kelompok): array
{
    return collect($kelompok)->flatMap(fn (array $tabel) => collect($tabel)->flatMap(
        fn (array $kolom, string $nama) => array_map(fn (string $satu) => "{$nama}.{$satu}", $kolom),
    )->values())->values()->all();
}

beforeEach(function () {
    Storage::fake('local');
    Filament::setCurrentPanel('admin');
    $this->accounts = app(AccountManager::class);
    $this->admin = User::factory()->role(RoleName::Admin)->create();
    $this->salah = User::factory()->role(RoleName::Kaprog)->create(['name' => 'Akun Salah', 'username' => 'salah.buat']);
    $this->siswa = User::factory()->create();
});

it('menghapus akun tanpa riwayat lewat layar Admin dan mencatatnya', function () {
    $this->actingAs($this->admin);
    $hapus = TestAction::make('hapus')->table($this->salah);

    Livewire::test(ManageUsers::class)
        ->assertActionVisible($hapus)
        ->assertActionEnabled($hapus)
        ->callAction($hapus, ['konfirmasi' => 'salah.buat'])
        ->assertHasNoFormErrors()
        ->assertNotified('Akun dihapus');

    expect(User::find($this->salah->id))->toBeNull();

    $log = AuditLog::where('action', 'user.deleted')->sole();
    expect($log->user_id)->toBe($this->admin->id)
        ->and($log->subject_type)->toBe('users')
        ->and($log->subject_id)->toBe($this->salah->id)
        ->and($log->before_data)->toMatchArray(['id' => $this->salah->id, 'username' => 'salah.buat', 'role' => 'kaprog'])
        ->and(array_keys($log->before_data))->toEqualCanonicalizing(['id', 'username', 'role'])
        ->and($log->after_data)->toBeNull();
});

it('menghapus siswa dari halaman profil lalu kembali ke daftar', function () {
    $this->actingAs($this->admin);

    Livewire::test(ViewUser::class, ['record' => $this->siswa->id])
        ->callAction('hapus', ['konfirmasi' => $this->siswa->username])
        ->assertHasNoFormErrors()
        ->assertRedirect(UserResource::getUrl());

    expect(User::find($this->siswa->id))->toBeNull();
});

it('menampilkan identitas akun dan menahan tombol sampai nama pengguna diketik ulang', function () {
    $this->actingAs($this->admin);
    $terkunci = fn ($page): bool => $page->instance()->getMountedAction()->getModalSubmitAction()->isDisabled();

    $page = Livewire::test(ManageUsers::class)->mountAction(TestAction::make('hapus')->table($this->salah))
        ->assertMountedActionModalSee(['Akun Salah', 'salah.buat', 'Kaprog']);
    expect($terkunci($page))->toBeTrue();

    $page->set('mountedActions.0.data.konfirmasi', 'salah');
    expect($terkunci($page))->toBeTrue();
    // Tombol yang dilewati tetap ditolak validasi server.
    $page->callMountedAction()->assertHasFormErrors(['konfirmasi']);
    expect(User::find($this->salah->id))->not->toBeNull();

    $page->set('mountedActions.0.data.konfirmasi', 'salah.buat');
    expect($terkunci($page))->toBeFalse();
});

it('menolak akun dengan riwayat', function (string $kolom) {
    riwayatAkun($kolom, $this->salah);

    expect($this->admin->can('offerDelete', $this->salah))->toBeTrue()
        ->and($this->admin->can('delete', $this->salah))->toBeFalse()
        ->and(fn () => $this->accounts->delete($this->salah, $this->admin))->toThrow(WorkflowException::class, MeaningfulHistory::BLOCKED)
        ->and(User::find($this->salah->id))->not->toBeNull()
        ->and(AuditLog::where('action', 'user.deleted')->exists())->toBeFalse();
})->with(fn () => kolomRujukan());

it('menyembunyikan Hapus pada akun dengan riwayat, dan menolak panggilan langsung', function () {
    riwayatAkun('approvals.reviewer_id', $this->salah);
    $this->actingAs($this->admin);
    $hapus = TestAction::make('hapus')->table($this->salah);

    Livewire::test(ManageUsers::class)->assertActionHidden($hapus)->assertActionVisible(TestAction::make('arsipkan')->table($this->salah))
        ->call('mountAction', 'hapus', [], ['table' => true, 'recordKey' => (string) $this->salah->id])
        ->assertSet('mountedActions', [])
        ->call('callMountedAction');

    expect(User::find($this->salah->id))->not->toBeNull();
});

it('mendaftarkan setiap rujukan ke users sebagai menahan atau tidak menahan', function () {
    $kunciAsing = collect(DB::select(<<<'SQL'
        SELECT c.conrelid::regclass::text || '.' || a.attname AS kolom, c.confdeltype::text AS aksi
        FROM pg_constraint c
        CROSS JOIN LATERAL unnest(c.conkey) AS k(nomor)
        JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = k.nomor
        WHERE c.contype = 'f' AND c.confrelid = 'users'::regclass
        SQL))->pluck('aksi', 'kolom');
    // Rujukan tanpa kunci asing dikenali dari nama kolomnya.
    $tanpaKunci = collect(DB::select("SELECT table_name || '.' || column_name AS kolom FROM information_schema.columns
        WHERE table_schema = 'public' AND column_name LIKE '%user_id'"))->pluck('kolom');
    // borrower_id merujuk users lewat borrowings (id, user_id).
    $skema = $kunciAsing->keys()->merge($tanpaKunci)->push('borrowing_items.borrower_id')->unique()->values()->all();

    $menahan = kolomRujukan();
    $tidak = rujukanTerdaftar(MeaningfulHistory::ACCOUNT_IGNORED);

    expect([...$menahan, ...$tidak])->toEqualCanonicalizing($skema)->and(array_intersect($menahan, $tidak))->toBe([])
        // Yang menahan dijaga RESTRICT, yang tidak menahan tidak boleh menggagalkan penghapusan.
        ->and($kunciAsing->only($menahan)->unique()->values()->all())->toBe(['r'])
        ->and($kunciAsing->only($tidak)->sortKeys()->all())->toBe(['push_subscriptions.user_id' => 'c', 'scanner_sessions.user_id' => 'c', 'survey_responses.user_id' => 'n', 'users.archived_by' => 'n']);
});

it('menolak menghapus diri sendiri', function () {
    User::factory()->role(RoleName::Admin)->create();

    expect($this->admin->can('offerDelete', $this->admin))->toBeFalse()
        ->and(fn () => $this->accounts->delete($this->admin, $this->admin))->toThrow(AuthorizationException::class)
        ->and(User::find($this->admin->id))->not->toBeNull();

    $this->actingAs($this->admin);
    Livewire::test(ManageUsers::class)->assertActionHidden(TestAction::make('hapus')->table($this->admin));
});

it('menolak menghapus Admin aktif terakhir', function () {
    $pelaku = User::factory()->role(RoleName::Admin)->create();
    expect($pelaku->can('delete', $this->admin))->toBeTrue();

    // Pelaku diarsipkan selagi sesinya masih memegang data lama.
    User::query()->whereKey($pelaku->id)->update(['archived_at' => now()]);

    expect($pelaku->is_active)->toBeTrue()
        ->and($pelaku->can('delete', $this->admin))->toBeFalse()
        ->and(fn () => $this->accounts->delete($this->admin, $pelaku))->toThrow(AuthorizationException::class)
        ->and(User::find($this->admin->id))->not->toBeNull();
});

it('memeriksa ulang pelaku dari database, bukan dari sesi', function () {
    $pelaku = User::factory()->role(RoleName::Admin)->create();
    User::query()->whereKey($pelaku->id)->update(['archived_at' => now()]);

    expect(fn () => $this->accounts->delete($this->salah, $pelaku))->toThrow(AuthorizationException::class)
        ->and(User::find($this->salah->id))->not->toBeNull();
});

it('menolak Toolman dan Kaprog walau memanggil aksinya langsung', function (RoleName $role) {
    $pelaku = User::factory()->role($role)->create();
    $this->actingAs($pelaku);

    foreach ([$this->siswa, $this->salah] as $akun) {
        expect($pelaku->can('delete', $akun))->toBeFalse()
            ->and(fn () => $this->accounts->delete($akun, $pelaku))->toThrow(AuthorizationException::class);
    }

    Livewire::test(ManageUsers::class)
        ->assertActionHidden(TestAction::make('hapus')->table($this->siswa))
        ->call('mountAction', 'hapus', [], ['table' => true, 'recordKey' => (string) $this->siswa->id])
        ->assertSet('mountedActions', [])
        ->call('callMountedAction');

    Livewire::test(ViewUser::class, ['record' => $this->siswa->id])
        ->assertActionHidden('hapus')
        ->call('mountAction', 'hapus')
        ->assertSet('mountedActions', [])
        ->call('callMountedAction');

    expect(User::whereKey([$this->siswa->id, $this->salah->id])->count())->toBe(2)
        ->and(AuditLog::where('action', 'user.deleted')->exists())->toBeFalse();
})->with([RoleName::Toolman, RoleName::Kaprog]);

it('menghapus foto profil dan sesi akun, bukan milik akun lain', function () {
    foreach ([$this->salah, $this->siswa] as $akun) {
        $this->accounts->update($akun, [
            'avatar' => UploadedFile::fake()->image('foto.jpg', 200, 200),
            'class_name' => 'XI TKJ 1',
        ], $this->admin);
        DB::table('sessions')->insert(['id' => "sesi-{$akun->id}", 'user_id' => $akun->id, 'payload' => '', 'last_activity' => 0]);
    }
    $foto = $this->salah->fresh()->avatar_path;
    $fotoLain = $this->siswa->fresh()->avatar_path;
    Storage::disk('local')->assertExists([$foto, $fotoLain]);

    $this->accounts->delete($this->salah, $this->admin);

    Storage::disk('local')->assertMissing($foto);
    Storage::disk('local')->assertExists($fotoLain);
    expect(DB::table('sessions')->pluck('id')->all())->toBe(["sesi-{$this->siswa->id}"]);
});

it('tidak menyentuh foto bila penghapusan baris dibatalkan', function () {
    $this->accounts->update($this->salah, ['avatar' => UploadedFile::fake()->image('foto.jpg', 200, 200)], $this->admin);
    $foto = $this->salah->fresh()->avatar_path;

    expect(fn () => DB::transaction(function () {
        $this->accounts->delete($this->salah, $this->admin);

        throw new RuntimeException('batal');
    }))->toThrow(RuntimeException::class, 'batal');

    expect(User::find($this->salah->id))->not->toBeNull();
    Storage::disk('local')->assertExists($foto);
});

it('tetap menghapus baris bila berkas foto gagal dihapus', function (bool $melempar) {
    Exceptions::fake();
    $this->salah->forceFill(['avatar_path' => 'avatars/rusak.jpg'])->save();

    $disk = Mockery::mock(Filesystem::class);
    $hapus = $disk->shouldReceive('delete')->once()->with('avatars/rusak.jpg');
    $melempar ? $hapus->andThrow(new RuntimeException('disk mati')) : $hapus->andReturnFalse();
    Storage::set('local', $disk);

    $this->accounts->delete($this->salah, $this->admin);

    expect(User::find($this->salah->id))->toBeNull()
        ->and(AuditLog::where('action', 'user.deleted')->count())->toBe(1);
    Exceptions::assertReported(RuntimeException::class);
})->with(['melempar galat' => [true], 'mengembalikan false' => [false]]);

it('tidak menyimpan kata sandi atau hash di audit', function () {
    $hash = $this->salah->fresh()->password;

    $this->accounts->delete($this->salah, $this->admin);

    // Garis miring di hash bcrypt tidak boleh lolos karena di-escape JSON.
    $audit = json_encode(AuditLog::all(), JSON_UNESCAPED_SLASHES);
    expect($audit)->toContain('salah.buat')
        ->not->toContain('kata-sandi-tes')->not->toContain($hash)->not->toContain('password');
});

it('mengunci baris akun sebelum memeriksa riwayat dan menghapus', function () {
    DB::enableQueryLog();
    $this->accounts->delete($this->salah, $this->admin);
    $kueri = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    $kunci = $kueri->search(fn (string $sql) => str_contains($sql, 'from "users"') && str_contains($sql, 'for update'));
    $riwayat = $kueri->search(fn (string $sql) => str_contains($sql, 'FROM borrowings WHERE'));
    $hapus = $kueri->search(fn (string $sql) => str_starts_with($sql, 'delete from "users"'));

    expect($kunci)->toBeInt()->toBeLessThan($riwayat)
        ->and($riwayat)->toBeInt()->toBeLessThan($hapus);
});

it('menolak mengubah akun yang sudah dihapus tanpa meninggalkan foto', function () {
    $lama = User::find($this->salah->id);
    $this->accounts->delete($this->salah, $this->admin);

    expect(fn () => $this->accounts->update($lama, ['avatar' => UploadedFile::fake()->image('foto.jpg', 200, 200)], $this->admin))
        ->toThrow(ModelNotFoundException::class);
    expect(Storage::disk('local')->allFiles('avatars'))->toBe([]);
});

it('menolak peran palsu dari layar Toolman', function () {
    $toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->actingAs($toolman);
    $sebelum = User::count();

    foreach ([$this->admin, $toolman, $this->salah] as $peran) {
        Livewire::test(ManageUsers::class)
            ->callAction('create', [
                'name' => 'Palsu', 'username' => 'palsu', 'password' => 'kata-sandi-baru',
                'role_id' => $peran->role_id, 'class_name' => 'XI TKJ 1',
            ])
            ->assertHasFormErrors(['role_id']);
    }

    expect(User::count())->toBe($sebelum);
});
