<?php

use App\Enums\BorrowingStatus;
use App\Enums\ConditionStatus;
use App\Enums\InspectionResult;
use App\Enums\OperationalStatus;
use App\Enums\RoleName;
use App\Filament\Admin\Resources\BorrowingResource\Pages\ListBorrowings;
use App\Filament\Admin\Widgets\GrafikMasalah;
use App\Filament\Support\MisiDemo;
use App\Filament\Survei\IsiSurveiPetugas;
use App\Models\Approval;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Models\BorrowingSanction;
use App\Models\CatalogItem;
use App\Models\DemoRoom;
use App\Models\DueExtension;
use App\Models\FollowUp;
use App\Models\FollowUpMessage;
use App\Models\FollowUpPhoto;
use App\Models\Inspection;
use App\Models\Role;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\SurveyResponse;
use App\Models\User;
use App\Notifications\BarangTerlambat;
use App\Notifications\KerusakanDiteruskan;
use App\Notifications\PengajuanBaru;
use App\Services\AccountManager;
use App\Services\BorrowingWorkflow;
use App\Services\CatalogStatus;
use App\Services\ConsumableWorkflow;
use App\Services\DemoStockSource;
use App\Services\DueExtensionService;
use App\Services\FollowUps;
use App\Services\LoanGroups;
use App\Services\RuangDemo;
use App\Services\SanctionService;
use App\Services\StockService;
use App\Support\Demo\RuangScope;
use Filament\Facades\Filament;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * Ruang demo sekali pakai (P35). Grup "ruang-demo" menyalakan PIKAT_FITUR_DEMO sebelum aplikasi dibuat (tests/TestCase.php),
 * karena scope, rute, dan jadwalnya dipasang saat boot. Lingkungannya tetap "testing".
 */

function jadwalBersihkan(): ?object
{
    return collect(app(Schedule::class)->events())->first(fn ($jadwal) => str_contains((string) $jadwal->command, 'pikat:bersihkan-demo'));
}

describe('gerbang mati', function () {
    it('tidak memasang tombol, rute, scope, jadwal, maupun perintah', function () {
        $this->seed();

        foreach (['/siswa/login', '/admin/login'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('Mulai demo')->assertDontSee('pikat-demo', false);
        }

        foreach (['/demo/mulai', '/demo/mulai/toolman', '/demo/peran/toolman'] as $url) {
            $this->post($url)->assertNotFound();
        }

        foreach (array_keys(RuangScope::PETA) as $model) {
            expect($model::hasGlobalScope(RuangScope::class))->toBeFalse($model);
        }

        expect(Route::has('demo.mulai'))->toBeFalse()->and(Route::has('demo.peran'))->toBeFalse()
            ->and(jadwalBersihkan())->toBeNull()->and(RuangDemo::aktif())->toBeFalse();
        $this->artisan('pikat:bersihkan-demo')->expectsOutputToContain('Ditolak')->assertFailed();
    });

    it('tidak menganggap ruang aktif bila gerbang menyala tanpa scope terpasang', function () {
        config(['pikat-demo.aktif' => true]);

        expect(MisiDemo::aktif())->toBeTrue()->and(RuangDemo::aktif())->toBeFalse();
        $this->get('/siswa/login')->assertOk()->assertDontSee('Mulai demo');
    });

    it('menolak akun ruang yang tertinggal setelah fitur demo dimatikan', function () {
        $ruang = DemoRoom::create(['kode' => 'sisa', 'created_at' => now(), 'last_active_at' => now()]);
        $sisa = User::factory()->role(RoleName::Toolman)->create();
        $sisa->forceFill(['demo_room_id' => $ruang->id])->save();

        expect($sisa->panelSendiri())->toBeNull();
        $this->actingAs($sisa)->get('/admin/meja')->assertForbidden();
    });
});

describe('gerbang menyala', function () {
    beforeEach(function () {
        $this->freezeSecond();
        Storage::fake('local');
        $this->seed();
        User::query()->update(['must_change_password' => false]);
        $this->admin = User::firstWhere('username', 'admin');
        $this->alur = app(BorrowingWorkflow::class);

        /** Ruang baru dengan ketiga akunnya. */
        $this->ruang = function (string $ip = '10.0.0.1'): object {
            auth()->logout();
            $layanan = app(RuangDemo::class);
            $ruang = $layanan->buat($ip);

            return (object) ['id' => $ruang->id, ...collect(RuangDemo::PERAN)->map(fn ($_, string $peran) => $layanan->akun($ruang, $peran))->all()];
        };
        $this->unit = fn (): Asset => Asset::query()->allocatable()->whereIn('catalog_item_id', CatalogItem::query()->listed(new User)->select('id'))->orderBy('id')->firstOrFail();
        $this->ajukan = function (User $siswa, ?Asset $unit = null): Borrowing {
            $this->actingAs($siswa);

            return $this->alur->request($siswa, 'praktik jaringan', now()->addHours(3), [($unit ?? ($this->unit)())->catalog_item_id => 1], true);
        };
        $this->serahkan = function (object $ruang, ?Asset $unit = null): Borrowing {
            $unit ??= ($this->unit)();
            $pinjaman = ($this->ajukan)($ruang->siswa, $unit);
            $this->actingAs($ruang->toolman);
            $this->alur->approve($pinjaman, $ruang->toolman, [$pinjaman->items()->sole()->id => $unit->id], now()->addHours(3));

            return $this->alur->checkout($pinjaman, $ruang->toolman);
        };
        /** Terlambat, kembali rusak, diteruskan, dan dipesani: mengisi semua tabel yang di-scope. */
        $this->lengkap = function (object $ruang): Borrowing {
            $pinjaman = ($this->serahkan)($ruang);
            $item = $pinjaman->items()->sole();
            app(DueExtensionService::class)->request($pinjaman, $ruang->siswa, now()->addHours(5), 'belum selesai');
            app(DueExtensionService::class)->reject(DueExtension::query()->where('borrowing_id', $pinjaman->id)->sole(), $ruang->toolman, 'dipakai kelas lain');
            $this->travel(4)->hours();
            $this->alur->receive($pinjaman, $ruang->toolman, [$item->id]);
            $this->alur->inspect($item, $ruang->toolman, InspectionResult::Damaged, ConditionStatus::Damaged, 'port rusak', [UploadedFile::fake()->image('port.jpg', 40, 30)]);
            $kasus = FollowUp::query()->where('borrowing_item_id', $item->id)->sole();
            app(FollowUps::class)->forward($kasus, $ruang->toolman, 'mohon dicek');
            $this->actingAs($ruang->kaprog);
            app(FollowUps::class)->sendMessage($kasus, $ruang->kaprog, 'temui saya di lab');

            return $pinjaman;
        };
        $this->notifikasi = fn (User $user, string $jenis): int => DatabaseNotification::where('notifiable_id', $user->id)->where('type', $jenis)->count();
        $this->mulai = fn (string $peran = '', string $ip = '10.0.0.1') => $this->withServerVariables(['REMOTE_ADDR' => $ip])->post('/demo/mulai'.($peran === '' ? '' : "/{$peran}"));
        /** Browser lain: tanpa sesi dan tanpa cookie. */
        $this->browserBaru = function (): void {
            auth()->logout();
            $this->flushSession();
            $this->defaultCookies = [];
        };
    });

    describe('mulai demo', function () {
        it('menampilkan satu tombol utama, tautan peran lain, dan form login biasa', function (string $url) {
            $this->get($url)->assertOk()->assertSeeInOrder(['Mulai demo', 'Mulai dari peran lain', 'Toolman', 'Kaprog', 'Nama pengguna', 'Kata sandi']);
        })->with(['/siswa/login', '/admin/login']);

        it('membuat satu ruang dengan tiga akun lalu masuk sebagai siswa', function () {
            ($this->mulai)()->assertRedirect(url('/siswa/katalog'))->assertCookie(RuangDemo::COOKIE, (string) DemoRoom::sole()->id);

            $ruang = DemoRoom::sole();
            $akun = User::withoutGlobalScopes()->where('demo_room_id', $ruang->id)->orderBy('id')->get();

            expect($akun->pluck('username')->all())->toBe(["demo-{$ruang->kode}-siswa", "demo-{$ruang->kode}-toolman", "demo-{$ruang->kode}-kaprog"])
                ->and($akun->pluck('name')->all())->toBe(['Siswa Demo', 'Toolman Demo', 'Kaprog Demo'])
                ->and($akun->pluck('must_change_password')->unique()->all())->toBe([false]);
            $this->assertAuthenticatedAs($akun[0]);
            $this->get('/siswa/katalog')->assertOk()->assertSee('"akun":"'.$akun[0]->username.'"', false);
        });

        it('masuk dengan peran lain tetapi tetap membuat ruang lengkap', function (string $peran, string $url) {
            ($this->mulai)($peran)->assertRedirect(url($url));

            expect(auth()->user()->username)->toEndWith("-{$peran}")->and(User::withoutGlobalScopes()->whereNotNull('demo_room_id')->count())->toBe(3);
            $this->get($url)->assertOk();
        })->with([['toolman', '/admin/meja'], ['kaprog', '/admin/ringkasan']]);

        it('selalu membuat ruang dan akun baru, juga dari browser yang sama', function (string $peran) {
            $cookie = ($this->mulai)($peran)->getCookie(RuangDemo::COOKIE)->getValue();
            $pertama = auth()->user();

            ($this->browserBaru)();
            $this->withCookie(RuangDemo::COOKIE, $cookie);
            ($this->mulai)($peran)->assertCookie(RuangDemo::COOKIE, (string) DemoRoom::query()->latest('id')->first()->id);

            // Akun baru berarti kunci localStorage baru, jadi sambutan dan animasi tur tampil lagi.
            expect(DemoRoom::count())->toBe(2)->and(auth()->user()->is($pertama))->toBeFalse()
                ->and(auth()->user()->demo_room_id)->not->toBe($pertama->demo_room_id)
                ->and(auth()->user()->username)->toEndWith("-{$peran}");
        })->with(['siswa', 'toolman', 'kaprog']);

        it('tidak mengeluarkan akun biasa yang sedang login', function () {
            $this->actingAs($this->admin);
            ($this->mulai)()->assertRedirect('/');
            $this->assertAuthenticatedAs($this->admin);
            expect(DemoRoom::count())->toBe(0);
        });

        it('membatasi ruang baru per alamat IP', function () {
            config(['pikat-demo.ruang.batas_per_jam' => 2]);

            foreach (range(1, 2) as $_) {
                ($this->browserBaru)();
                ($this->mulai)();
            }

            ($this->browserBaru)();
            ($this->mulai)()->assertRedirect('/siswa/login');
            $this->get('/siswa/login')->assertSee('sudah banyak ruang demo dibuat dari jaringan ini');
            $this->assertGuest();

            ($this->mulai)('', '10.0.0.2')->assertRedirect(url('/siswa/katalog'));
            expect(DemoRoom::count())->toBe(3);
        });

        it('menolak dengan sopan bila semua ruang terpakai, dan ruang tidak aktif tidak dihitung', function () {
            config(['pikat-demo.ruang.batas_aktif' => 1]);
            ($this->mulai)();

            ($this->browserBaru)();
            ($this->mulai)()->assertRedirect('/siswa/login');
            $this->get('/siswa/login')->assertSee('semua ruang demo sedang dipakai');

            $this->travel(121)->minutes();
            ($this->mulai)()->assertRedirect(url('/siswa/katalog'));
        });
    });

    describe('isolasi', function () {
        it('mendaftarkan setiap tabel yang merujuk pengguna atau turunannya', function () {
            $peta = array_map(fn (string $model): string => (new $model)->getTable(), array_keys(RuangScope::PETA));
            $tabel = collect(DB::select("SELECT DISTINCT conrelid::regclass::text AS asal FROM pg_constraint
                WHERE contype = 'f' AND confrelid::regclass::text IN ('users', 'borrowings', 'borrowing_items', 'follow_ups')"))->pluck('asal');

            // Dipakai bersama atau hanya dibaca Admin. Notifikasi sudah per penerima. Akun ruang demo tidak bisa mendaftarkan
            // perangkat, dan langganan hanya dibaca pemiliknya.
            expect($tabel->diff($peta)->sort()->values()->all())->toBe(['photos', 'push_subscriptions', 'scanner_sessions', 'survey_responses']);
        });

        it('hanya memperlihatkan isi ruang sendiri di setiap model, dan semuanya kepada Admin', function () {
            $a = ($this->ruang)();
            ($this->lengkap)($a);
            $b = ($this->ruang)('10.0.0.2');
            ($this->lengkap)($b);

            $model = [Borrowing::class, BorrowingItem::class, Approval::class, DueExtension::class, BorrowingSanction::class, Inspection::class, FollowUp::class, FollowUpMessage::class, FollowUpPhoto::class];
            auth()->logout();
            $semua = collect($model)->mapWithKeys(fn (string $kelas) => [$kelas => $kelas::query()->pluck('id')->all()]);

            foreach ([$a, $b] as $ruang) {
                foreach (['siswa', 'toolman', 'kaprog'] as $peran) {
                    $this->actingAs($ruang->{$peran});
                    expect(User::query()->pluck('demo_room_id')->unique()->all())->toBe([$ruang->id])
                        ->and(AuditLog::query()->with('user')->get()->pluck('user.demo_room_id')->unique()->all())->toBe([$ruang->id]);

                    foreach ($model as $kelas) {
                        // Tiap ruang mengisi tepat separuh.
                        expect($kelas::query()->count())->toBe(intdiv(count($semua[$kelas]), 2), $kelas)->toBeGreaterThan(0);
                    }
                }
            }

            $this->actingAs($a->toolman);
            $milikA = Borrowing::query()->sole()->id;
            $this->actingAs($b->toolman);
            expect(Borrowing::query()->sole()->id)->not->toBe($milikA)->and(Borrowing::query()->find($milikA))->toBeNull();

            $this->actingAs($this->admin);
            foreach ($model as $kelas) {
                expect($kelas::query()->pluck('id')->all())->toBe($semua[$kelas], $kelas);
            }
        });

        it('menutup halaman, layanan, dan foto milik ruang lain', function () {
            $a = ($this->ruang)();
            $b = ($this->ruang)('10.0.0.2');
            $milikA = ($this->ajukan)($a->siswa);
            $milikB = ($this->ajukan)($b->siswa);

            $this->actingAs($b->siswa)->get('/siswa/pinjaman')->assertOk()
                ->assertSee($milikB->transaction_number)->assertDontSee($milikA->transaction_number);
            Storage::fake(AccountManager::AVATAR_DISK)->put('avatar/a.jpg', 'isi');
            $a->siswa->forceFill(['avatar_path' => 'avatar/a.jpg'])->save();
            $this->actingAs($a->toolman)->get("/media/avatar/{$a->siswa->id}")->assertOk();

            $this->actingAs($b->toolman)->get('/admin/meja')->assertOk();
            $this->get("/admin/pengajuan/{$milikB->id}")->assertOk();
            $this->get("/admin/pengajuan/{$milikA->id}")->assertNotFound();
            $this->get("/media/avatar/{$a->siswa->id}")->assertNotFound();

            ($this->lengkap)($a);
            $foto = FollowUpPhoto::query()->withoutGlobalScopes()->sole()->url();
            $this->actingAs($a->kaprog)->get($foto)->assertOk();
            $this->actingAs($b->toolman)->get($foto)->assertNotFound();

            Filament::setCurrentPanel('admin');
            Livewire::test(ListBorrowings::class)->assertCanSeeTableRecords([$milikB])->assertCanNotSeeTableRecords([$milikA]);
            expect(fn () => $this->alur->reject($milikA, $b->toolman, 'iseng'))->toThrow(ModelNotFoundException::class)
                ->and(Borrowing::tabCounts()['semua'])->toBe(1);

            $this->actingAs($this->admin);
            Livewire::test(ListBorrowings::class)->assertCanSeeTableRecords([$milikA, $milikB]);
        });

        it('memakai aset dan stok bersama: unit di ruang lain tidak tersedia, tanpa nama peminjamnya', function () {
            $a = ($this->ruang)();
            $b = ($this->ruang)('10.0.0.2');
            $unit = ($this->unit)();
            $tersedia = fn (): int => CatalogItem::query()->withAvailableCount()->find($unit->catalog_item_id)->available_count;
            $awal = $tersedia();

            // Disetujui saja: status operasional unit belum berubah, hanya alokasinya.
            $pinjaman = ($this->ajukan)($a->siswa, $unit);
            $this->actingAs($a->toolman);
            $this->alur->approve($pinjaman, $a->toolman, [$pinjaman->items()->sole()->id => $unit->id], now()->addHours(3));

            $this->actingAs($b->siswa);
            expect($tersedia())->toBe($awal - 1)->and($unit->fresh()->allocationBlockReason())->not->toBeNull();

            $this->actingAs($a->toolman);
            $this->alur->checkout($pinjaman, $a->toolman);
            $peminjam = fn (): array => app(CatalogStatus::class)->borrowers(app(LoanGroups::class)->cards(auth()->user())->only(["jenis:{$unit->catalog_item_id}"]), auth()->user());
            expect($peminjam())->toHaveKey("jenis:{$unit->catalog_item_id}");
            $this->actingAs($b->siswa);
            expect($peminjam())->toBe([])
                ->and(CatalogItem::query()->withCardCounts($b->siswa)->find($unit->catalog_item_id)->issued_count)->toBe(1);
        });

        it('menghitung stok yang dipesan ruang lain, tetapi tidak memperlihatkan serah-terimanya', function () {
            app(DemoStockSource::class)->sync();
            $saldo = StockBalance::query()->where('quantity', '>=', 4)->orderBy('id')->firstOrFail();
            $a = ($this->ruang)();
            $b = ($this->ruang)('10.0.0.2');
            $minta = app(ConsumableWorkflow::class);

            $this->actingAs($a->siswa);
            $permintaan = $minta->request($a->siswa, 'praktik', [$saldo->catalog_item_id => 2]);
            $this->actingAs($a->toolman);
            $minta->approve($permintaan, $a->toolman, [$permintaan->items()->sole()->id => 2]);

            $this->actingAs($b->toolman);
            expect(app(StockService::class)->reserved([$saldo->catalog_item_id]))->toBe([$saldo->catalog_item_id => 2]);

            $this->actingAs($a->toolman);
            $minta->handover($permintaan, $a->toolman);
            expect(StockMovement::query()->whereNotNull('borrowing_item_id')->count())->toBe(1);
            $this->actingAs($b->toolman);
            expect(StockMovement::query()->whereNotNull('borrowing_item_id')->count())->toBe(0)
                ->and(StockMovement::query()->count())->toBeGreaterThan(0)
                ->and($saldo->fresh()->quantity)->toBe($saldo->quantity - 2);
        });

        it('memasukkan akun yang dibuat Toolman ruang ke ruang itu', function () {
            $a = ($this->ruang)();
            $this->actingAs($a->toolman);
            $baru = app(AccountManager::class)->create([
                'role_id' => Role::idFor(RoleName::Student), 'name' => 'Teman', 'username' => 'teman', 'password' => 'rahasia-sekali', 'class_name' => 'XI TKJ 1',
            ], $a->toolman);

            expect($baru->demo_room_id)->toBe($a->id);
        });

        it('menghitung grafik Kaprog dari ruangnya saja', function () {
            $a = ($this->ruang)();
            ($this->lengkap)($a);
            $b = ($this->ruang)('10.0.0.2');
            $hitung = fn () => (fn () => $this->hitung())->call(new GrafikMasalah);

            $this->actingAs($a->kaprog);
            expect($hitung())->not->toBe([]);
            $this->actingAs($b->kaprog);
            expect($hitung())->toBe([]);
        });

        it('tetap membuka halaman bila Admin memproses transaksi ruang', function () {
            $a = ($this->ruang)();
            $pinjaman = ($this->lengkap)($a);
            $kasus = FollowUp::query()->sole();
            $this->actingAs($this->admin);
            app(FollowUps::class)->writeOff($kasus, $this->admin, 'tidak bisa diperbaiki');
            app(SanctionService::class)->releaseAll($a->siswa, $this->admin, 'sudah dibicarakan');

            $this->actingAs($a->kaprog)->get("/admin/tindak-lanjut/{$kasus->id}")->assertOk();
            $this->actingAs($a->toolman)->get("/admin/pengajuan/{$pinjaman->id}")->assertOk()->assertDontSee($this->admin->name);
        });
    });

    describe('notifikasi', function () {
        it('mengirim ke petugas di ruang yang sama saja', function () {
            $a = ($this->ruang)();
            $b = ($this->ruang)('10.0.0.2');
            $biasa = User::withoutGlobalScopes()->firstWhere('username', 'toolman');
            ($this->lengkap)($a);

            expect(($this->notifikasi)($a->toolman, PengajuanBaru::class))->toBe(1)
                ->and(($this->notifikasi)($a->kaprog, KerusakanDiteruskan::class))->toBe(1)
                ->and(DatabaseNotification::whereIn('notifiable_id', [$b->siswa->id, $b->toolman->id, $b->kaprog->id, $biasa->id, $this->admin->id])->count())->toBe(0);
        });

        it('mengirim pengajuan akun biasa ke petugas biasa saja', function () {
            $a = ($this->ruang)();
            ($this->ajukan)(User::withoutGlobalScopes()->firstWhere('username', 'siswa'));

            expect(($this->notifikasi)(User::withoutGlobalScopes()->firstWhere('username', 'toolman'), PengajuanBaru::class))->toBe(1)
                ->and(($this->notifikasi)($a->toolman, PengajuanBaru::class))->toBe(0);
        });

        it('mengirim keterlambatan dari penjadwal ke Toolman ruangnya', function () {
            $a = ($this->ruang)();
            $b = ($this->ruang)('10.0.0.2');
            ($this->serahkan)($a);
            auth()->logout();
            $this->travel(4)->hours();
            $this->artisan('pikat:periksa-terlambat')->assertSuccessful();

            expect(($this->notifikasi)($a->toolman, BarangTerlambat::class))->toBe(1)
                ->and(DatabaseNotification::where('type', BarangTerlambat::class)->count())->toBe(1)
                ->and(($this->notifikasi)($b->toolman, BarangTerlambat::class))->toBe(0);
        });
    });

    describe('pindah peran', function () {
        it('berpindah di ruang sendiri dengan sesi baru dan tercatat di audit', function () {
            $cookie = ($this->mulai)()->getCookie(RuangDemo::COOKIE)->getValue();
            $this->withCookie(RuangDemo::COOKIE, $cookie);
            $siswa = auth()->user();
            $this->get('/siswa/katalog')->assertOk()->assertSee('Lihat sebagai Toolman')->assertSee('Lihat sebagai Kaprog')->assertDontSee('Lihat sebagai Siswa');
            $sesi = session()->getId();
            session()->put('sisa', 'keranjang');

            $this->post('/demo/peran/toolman')->assertRedirect(url('/admin/meja'));
            expect(auth()->user()->demo_room_id)->toBe($siswa->demo_room_id)->and(auth()->user()->hasRole(RoleName::Toolman))->toBeTrue()
                ->and(session()->getId())->not->toBe($sesi)->and(session()->has('sisa'))->toBeFalse()
                ->and(AuditLog::query()->where('action', 'demo.role_switched')->sole()->user_id)->toBe($siswa->id);

            // Sesi baru diterima halaman berikutnya, dan bisa kembali.
            $this->get('/admin/meja')->assertOk()->assertSee('Lihat sebagai Siswa');
            $this->post('/demo/peran/siswa')->assertRedirect(url('/siswa/katalog'));
            $this->assertAuthenticatedAs($siswa);
        });

        it('ditolak bila cookie menunjuk ruang lain atau tidak ada', function () {
            $a = ($this->ruang)();
            $b = ($this->ruang)('10.0.0.2');

            $this->actingAs($a->siswa)->post('/demo/peran/toolman')->assertForbidden();
            $this->withCookie(RuangDemo::COOKIE, (string) $b->id)->post('/demo/peran/toolman')->assertForbidden();
            $this->assertAuthenticatedAs($a->siswa);
        });

        it('ditolak untuk akun biasa, tamu, dan peran di luar ruang', function () {
            $a = ($this->ruang)();
            $this->withCookie(RuangDemo::COOKIE, (string) $a->id)->post('/demo/peran/toolman')->assertRedirect('/siswa/login');

            $this->actingAs($this->admin)->post('/demo/peran/toolman')->assertForbidden();
            $this->get('/admin/meja')->assertOk()->assertDontSee('Lihat sebagai');
            $this->actingAs($a->siswa)->post('/demo/peran/admin')->assertNotFound();
        });
    });

    describe('aktivitas dan pembersihan', function () {
        it('mencatat aktivitas paling sering sekali per menit', function () {
            $a = ($this->ruang)();
            $this->actingAs($a->siswa);
            $tulis = 0;
            DB::listen(function ($query) use (&$tulis): void {
                $tulis += (int) (str_starts_with($query->sql, 'update "demo_rooms"'));
            });
            $awal = DemoRoom::sole()->last_active_at;

            $this->travel(30)->seconds();
            $this->get('/siswa/katalog')->assertOk();
            expect(DemoRoom::sole()->last_active_at)->toEqual($awal);

            $this->travel(31)->seconds();
            $this->get('/siswa/katalog')->assertOk();
            expect(DemoRoom::sole()->last_active_at->gt($awal))->toBeTrue()->and($tulis)->toBeGreaterThan(0);
        });

        it('menghapus ruang tidak aktif saja, mengembalikan unit dan stok, dan mempertahankan survei', function () {
            app(DemoStockSource::class)->sync();
            $saldo = StockBalance::query()->where('quantity', '>=', 4)->orderBy('id')->firstOrFail();
            $a = ($this->ruang)();
            $rusak = ($this->lengkap)($a)->items()->sole()->asset;
            app(SanctionService::class)->releaseAll($a->siswa, $a->toolman, 'tes');
            $dipinjam = ($this->serahkan)($a)->items()->sole()->asset;
            $minta = app(ConsumableWorkflow::class);
            $this->actingAs($a->siswa);
            $permintaan = $minta->request($a->siswa, 'praktik', [$saldo->catalog_item_id => 2]);
            $this->actingAs($a->toolman);
            $minta->approve($permintaan, $a->toolman, [$permintaan->items()->sole()->id => 2]);
            $minta->handover($permintaan, $a->toolman);
            app(StockService::class)->add($saldo->fresh(), $a->toolman, 3);
            DB::table('photos')->insert(['disk' => 'public', 'path' => 'photos/demo.jpg', 'uploaded_by' => $a->toolman->id]);
            $survei = SurveyResponse::create(['sumber' => 'demo', 'peran_akun' => 'toolman', 'user_id' => $a->toolman->id, 'identitas' => ['nama' => 'Rina'], 'jawaban' => [], 'created_at' => now()]);
            Storage::disk('local')->assertExists($foto = FollowUpPhoto::query()->sole()->path);
            expect($rusak->fresh()->operational_status)->toBe(OperationalStatus::Maintenance)
                ->and($dipinjam->fresh()->operational_status)->toBe(OperationalStatus::Borrowed);

            DemoRoom::query()->whereKey($a->id)->update(['last_active_at' => now()]);
            $this->travel(121)->minutes();
            $b = ($this->ruang)('10.0.0.2');
            $milikB = ($this->serahkan)($b);
            auth()->logout();
            $biasa = User::query()->whereNull('demo_room_id')->count();

            $this->artisan('pikat:bersihkan-demo')->expectsOutputToContain('1 ruang demo dihapus')->assertSuccessful();

            expect(DemoRoom::pluck('id')->all())->toBe([$b->id])
                ->and(User::query()->whereNull('demo_room_id')->count())->toBe($biasa)
                ->and(User::query()->where('demo_room_id', $b->id)->count())->toBe(3)
                ->and(User::query()->count())->toBe($biasa + 3)
                ->and(Borrowing::query()->pluck('id')->all())->toBe([$milikB->id])
                ->and([FollowUp::count(), FollowUpMessage::count(), FollowUpPhoto::count(), BorrowingSanction::count(), DueExtension::count()])->toBe([0, 0, 0, 0, 0])
                ->and(Storage::disk('local')->exists($foto))->toBeFalse()
                ->and(DatabaseNotification::whereNotIn('notifiable_id', User::query()->pluck('id'))->count())->toBe(0)
                ->and($rusak->fresh()->operational_status)->toBe(OperationalStatus::Ready)
                ->and($rusak->fresh()->condition_status)->toBe($rusak->condition_status === ConditionStatus::Damaged ? ConditionStatus::Good : $rusak->condition_status)
                ->and($dipinjam->fresh()->operational_status)->toBe(OperationalStatus::Ready)
                // Serah-terima kembali ke saldo, tambahan stok tetap: stok dipakai bersama.
                ->and($saldo->fresh()->quantity)->toBe($saldo->quantity + 3)
                ->and($survei->fresh()->user_id)->toBeNull()->and($survei->fresh()->peran_akun)->toBe('toolman')
                ->and(StockMovement::query()->latest('id')->first()->created_by)->toBe($this->admin->id)
                ->and(DB::table('photos')->where('path', 'photos/demo.jpg')->value('uploaded_by'))->toBe($this->admin->id);
        });

        it('berjalan di paket production selama fitur demo menyala, setiap 15 menit', function () {
            ($this->ruang)();
            auth()->logout();
            $this->travel(121)->minutes();
            $this->app['env'] = 'production';

            expect(jadwalBersihkan()?->expression)->toBe('*/15 * * * *');
            $this->artisan('pikat:bersihkan-demo')->assertSuccessful();
            expect(DemoRoom::count())->toBe(0);
        });

        it('dihapus semuanya oleh pikat:demo-reset, termasuk yang masih aktif', function () {
            ($this->lengkap)(($this->ruang)());
            ($this->ajukan)(($this->ruang)('10.0.0.2')->siswa);
            auth()->logout();
            $this->artisan('pikat:demo-reset --force')->assertSuccessful();

            expect(DemoRoom::count())->toBe(0)->and(User::query()->whereNotNull('demo_room_id')->count())->toBe(0)
                ->and(User::query()->count())->toBe(5)
                ->and(Borrowing::query()->where('status', BorrowingStatus::PendingApproval)->count())->toBe(1);
        });
    });

    it('menerima satu respons survei per ruang, dengan peran yang dicoba, dan sampai ke Admin', function () {
        $a = ($this->ruang)();
        $jawaban = [
            'persetujuan' => 'Bersedia', 'nama' => 'Rina', 'aktivitas' => 'Sekolah', 'jenjang' => 'SMK',
            'sekolah' => 'SMKN 1 Katapang', 'kelas' => 'XI TKJ 1', 'perangkat' => 'HP', 'hasil' => 'Berhasil coba sendiri',
            'bingung' => 'Tidak ada', 'kemudahan1' => 4, 'kemudahan2' => 2, 'kemudahan3' => 5, 'kemudahan4' => 1,
            'manfaat1' => 5, 'manfaat2' => 4, 'manfaat3' => 4, 'manfaat4' => 3, 'manfaat5' => 5, 'manfaat6' => 4, 'kritik_saran' => 'Jelas.',
        ];

        Livewire::actingAs($a->toolman)->test(IsiSurveiPetugas::class)->call('kirim', $jawaban, '')->assertReturned(['ok' => true]);
        expect(SurveyResponse::sole()->peran_akun)->toBe('toolman')
            ->and(DatabaseNotification::where('notifiable_id', $this->admin->id)->count())->toBe(1);

        session()->invalidate();
        Livewire::actingAs($a->kaprog)->test(IsiSurveiPetugas::class)->assertSet('terkirim', true)
            ->call('kirim', $jawaban, '')->assertReturned(fn (array $hasil): bool => isset($hasil['galat']['_']));
        expect(SurveyResponse::count())->toBe(1);
    })->group('survei-aktif');
})->group('ruang-demo');
