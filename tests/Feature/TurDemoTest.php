<?php

use App\Enums\ConditionStatus;
use App\Enums\InspectionResult;
use App\Enums\OperationalStatus;
use App\Enums\RoleName;
use App\Filament\Admin\Widgets\AntreanPemeriksaan;
use App\Filament\Admin\Widgets\AntreanPersetujuan;
use App\Filament\Student\Pages\Katalog;
use App\Filament\Student\Pages\Pesan;
use App\Filament\Support\TurDemo;
use App\Filament\Survei\IsiSurveiSiswa;
use App\Models\Asset;
use App\Models\Borrowing;
use App\Models\CatalogItem;
use App\Models\DemoRoom;
use App\Models\FollowUp;
use App\Models\FollowUpMessage;
use App\Models\SurveyResponse;
use App\Models\User;
use App\Services\BorrowingWorkflow;
use App\Services\ConsumableWorkflow;
use App\Services\DemoStockSource;
use App\Services\FollowUps;
use App\Services\LoanGroups;
use App\Services\RuangDemo;
use App\Services\TurRuang;
use App\Support\KartuPinjam;
use App\Support\Survei\EksporSurvei;
use Filament\Actions\View\ActionsRenderHook;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentView;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Livewire\Livewire;

/*
 * Tur satu cerita (P36). Hanya untuk akun ruang demo (P35), jadi tesnya memakai grup "ruang-demo".
 */

const HALAMAN_TUR = [
    'siswa' => [RoleName::Student, '/siswa/katalog'],
    'toolman' => [RoleName::Toolman, '/admin/meja'],
    'kaprog' => [RoleName::Kaprog, '/admin/ringkasan'],
];

/** Semua penanda yang dirender aplikasi. Lonceng milik Filament, dikenali dari kelasnya. */
const PENANDA_TUR = [
    'nav-katalog', 'nav-pinjaman', 'nav-pesan', 'nav-meja', 'nav-ringkasan', 'nav-tindak-lanjut',
    'tab-minta', 'cari-barang', 'aksi-pinjam', 'aksi-minta',
    'aksi-ajukan-pinjaman', 'jendela-ajukan', 'aksi-ajukan-permintaan', 'jendela-minta', 'status-pinjaman',
    'aksi-tinjau', 'jendela-tinjau', 'aksi-serahkan', 'jendela-serahkan',
    'aksi-terima', 'jendela-terima', 'aksi-periksa', 'jendela-periksa', 'aksi-teruskan', 'jendela-teruskan',
    'ringkasan-angka', 'aksi-lihat', 'kasus-ringkasan', 'aksi-kirim-pesan', 'jendela-kirim-pesan', 'pesan-kaprog',
];

function semuaLangkah(): array
{
    return TurRuang::bab()->flatMap(fn (array $bab) => $bab['langkah'])->all();
}

describe('tanpa ruang demo', function () {
    it('tidak memuat tur untuk akun biasa, di lingkungan apa pun', function (string $env, string $peran) {
        $this->app['env'] = $env;
        [$role, $url] = HALAMAN_TUR[$peran];

        $this->actingAs(User::factory()->role($role)->create())->get($url)->assertOk()
            ->assertDontSee('pikat-tur-data', false)
            ->assertDontSee('data-tour', false)
            ->assertDontSee('Selamat datang di demo PIKAT')
            ->assertDontSee('Ulangi tur');
        expect(Route::has('demo.tur'))->toBeFalse();
        $this->post('/demo/tur', ['aksi' => 'mulai'])->assertNotFound();
    })->with(['production', 'local', 'testing', 'demo'])->with(array_keys(HALAMAN_TUR));
});

describe('di ruang demo', function () {
    beforeEach(function () {
        $this->freezeSecond();
        $this->seed();
        User::query()->update(['must_change_password' => false]);
        $this->alur = app(BorrowingWorkflow::class);
        $this->tur = app(TurRuang::class);

        $this->ruang = function (string $ip = '10.0.0.1'): object {
            auth()->logout();
            $ruang = app(RuangDemo::class)->buat($ip);

            return (object) ['id' => $ruang->id, ...collect(RuangDemo::PERAN)->map(fn ($_, string $peran) => app(RuangDemo::class)->akun($ruang, $peran))->all()];
        };
        $this->unit = fn (): Asset => Asset::query()->allocatable()->whereIn('catalog_item_id', CatalogItem::query()->listed(new User)->select('id'))->orderBy('id')->firstOrFail();
        $this->ajukan = function (object $ruang, ?Asset $unit = null): Borrowing {
            $this->actingAs($ruang->siswa);

            return $this->alur->request($ruang->siswa, 'praktik', now()->addHours(3), [($unit ?? ($this->unit)())->catalog_item_id => 1], true);
        };
        $this->status = fn (object $ruang): DemoRoom => DemoRoom::findOrFail($ruang->id);
        $this->fakta = fn (object $ruang): array => $this->tur->fakta(($this->status)($ruang));
        /** Akun segar: relasi ruang dibaca ulang, seperti pada permintaan baru. */
        $this->sebagai = function (User $user) {
            $this->flushSession();

            return $this->actingAs(User::withoutGlobalScopes()->findOrFail($user->id));
        };
        $this->kirim = fn (User $user, string $aksi, array $isi = []) => ($this->sebagai)($user)->postJson('/demo/tur', ['aksi' => $aksi, ...$isi]);
    });

    it('memuat tur dan sambutan untuk ketiga peran', function () {
        $a = ($this->ruang)();

        foreach (HALAMAN_TUR as $peran => [$role, $url]) {
            $html = ($this->sebagai)($a->{$peran})->get($url)->assertOk()
                ->assertSee('id="pikat-tur-data"', false)->assertSee('/build/assets/pikat-tur-', false)
                ->assertSee('Selamat datang di demo PIKAT')
                ->assertSee('Kamu masuk sebagai <strong>'.TurDemo::PERAN[$peran].'</strong>', false)
                ->assertSee('Lewati bab ini')->assertSee('Keluar dari tur')->assertSee('Ulangi tur dari awal')
                // Sasaran langkah pertama Toolman. Kelas milik Filament: gagal di sini berarti berubah saat dinaikkan.
                ->assertSee('fi-topbar-database-notifications-btn', false)
                ->assertDontSee('cdn.jsdelivr', false)->assertDontSee('unpkg.com', false)
                ->getContent();
            // Sambutan dan penutup, masing-masing enam simpul.
            expect(substr_count($html, 'data-tur-simpul'))->toBe(12);
        }
    });

    it('tidak memuat tur untuk Admin di server demo', function () {
        ($this->sebagai)(User::withoutGlobalScopes()->firstWhere('username', 'admin'))->get('/admin/meja')->assertOk()
            ->assertDontSee('pikat-tur', false)->assertDontSee('data-tour', false);
    });

    it('menyimpan status tur per ruang dan melanjutkannya setelah pindah peran', function () {
        $a = ($this->ruang)();
        $b = ($this->ruang)('10.0.0.2');

        ($this->kirim)($a->siswa, 'mulai')->assertOk()->assertJson(['status' => 'jalan', 'langkah' => 'buka-katalog', 'fakta' => []]);
        ($this->ajukan)($a);
        ($this->kirim)($a->siswa, 'langkah', ['langkah' => 'lonceng'])->assertOk()->assertJson(['langkah' => 'lonceng', 'fakta' => ['diajukan']]);

        $this->withCookie(RuangDemo::COOKIE, (string) $a->id)->post('/demo/peran/toolman')->assertRedirect(url('/admin/meja'));
        expect(auth()->id())->toBe($a->toolman->id);
        $this->get('/admin/meja')->assertOk()->assertSee('"keadaan":{"status":"jalan","langkah":"lonceng","fakta":["diajukan"]}', false);

        expect(($this->status)($a)->tur_bab)->toBe('setujui')->and(($this->status)($b)->tur_status)->toBe('baru');
        ($this->sebagai)($b->toolman)->get('/admin/meja')->assertSee('"keadaan":{"status":"baru","langkah":null,"fakta":[]}', false);
    });

    it('menyasar pinjaman tur ruang sendiri, walau ruang ini dan ruang lain punya pengajuan lebih baru', function () {
        $a = ($this->ruang)();
        $b = ($this->ruang)('10.0.0.2');
        $units = Asset::query()->allocatable()->whereIn('catalog_item_id', CatalogItem::query()->listed(new User)->select('id'))->orderBy('id')->get()->unique('catalog_item_id')->values();

        ($this->kirim)($a->siswa, 'mulai');
        $milikTur = ($this->ajukan)($a, $units[0]);
        $lebihBaru = ($this->ajukan)($a, $units[1]);
        ($this->kirim)($b->siswa, 'mulai');
        $milikB = ($this->ajukan)($b, $units[2]);

        expect(($this->status)($a)->tur_pinjaman_id)->toBe($milikTur->id)->and(($this->status)($b)->tur_pinjaman_id)->toBe($milikB->id);

        $html = ($this->sebagai)($a->toolman)->get('/admin/meja')->assertOk()->getContent();
        expect(substr_count($html, 'data-tour="aksi-tinjau"'))->toBe(1);

        // Baris bertanda adalah baris pinjaman tur, di urutan mana pun ia tampil.
        $potong = fn (string $isi, string $tanda): string => Str::afterLast(Str::before($isi, $tanda), 'PJM-');
        expect('PJM-'.Str::before($potong($html, 'data-tour="aksi-tinjau"'), "\n"))->toContain($milikTur->transaction_number);

        $html = ($this->sebagai)($a->siswa)->get('/siswa/pinjaman')->assertOk()->getContent();
        expect(substr_count($html, 'data-tour="status-pinjaman"'))->toBe(1)
            ->and(Str::before(Str::after($html, 'data-tour="status-pinjaman"'), '</header>'))->toContain($milikTur->transaction_number)->not->toContain($lebihBaru->transaction_number);

        // Menyetujui pengajuan lain tidak memajukan tur.
        $this->actingAs($a->toolman);
        $this->alur->approve($lebihBaru, $a->toolman, [$lebihBaru->items()->sole()->id => $units[1]->id], now()->addHours(3));
        expect(($this->fakta)($a))->toBe(['diajukan']);
    });

    it('membaca fakta dari awal sampai pesan dibaca, lalu mencatat tur selesai', function () {
        app(DemoStockSource::class)->sync();
        $a = ($this->ruang)();
        ($this->kirim)($a->siswa, 'mulai');
        $unit = ($this->unit)();
        $pinjaman = ($this->ajukan)($a, $unit);
        $item = $pinjaman->items()->sole();
        $rj45 = CatalogItem::query()->requestable()->where('name', 'ilike', '%RJ45%')->firstOrFail();
        app(ConsumableWorkflow::class)->request($a->siswa, 'praktik', [$rj45->id => 2]);
        expect(($this->fakta)($a))->toBe(['permintaan-diajukan', 'diajukan']);

        $this->actingAs($a->toolman);
        $this->alur->approve($pinjaman, $a->toolman, [$item->id => $unit->id], now()->addHours(3));
        expect(($this->fakta)($a))->toContain('disetujui')->not->toContain('diserahkan');
        $this->alur->checkout($pinjaman, $a->toolman);
        expect(($this->fakta)($a))->toContain('diserahkan')->not->toContain('diterima');
        $this->alur->receive($pinjaman, $a->toolman, [$item->id]);
        expect(($this->fakta)($a))->toContain('diterima')->not->toContain('diperiksa');
        $this->alur->inspect($item, $a->toolman, InspectionResult::Damaged, ConditionStatus::Damaged, 'port rusak');
        expect(($this->fakta)($a))->toContain('diperiksa')->not->toContain('diteruskan')->not->toContain('lolos');

        $html = ($this->sebagai)($a->toolman)->get('/admin/meja')->getContent();
        expect($html)->toContain('data-tour="aksi-teruskan"');
        $kasus = FollowUp::query()->sole();
        app(FollowUps::class)->forward($kasus, $a->toolman);
        expect(($this->fakta)($a))->toContain('diteruskan')->not->toContain('pesan-dikirim');

        ($this->sebagai)($a->kaprog)->get('/admin/tindak-lanjut')->assertOk()->assertSee('data-tour="aksi-lihat"', false);
        $this->get("/admin/tindak-lanjut/{$kasus->id}")->assertOk()->assertSee('data-tour="kasus-ringkasan"', false)->assertSee('data-tour="aksi-kirim-pesan"', false);
        app(FollowUps::class)->sendMessage($kasus, $a->kaprog, 'temui saya');
        expect(($this->fakta)($a))->toContain('pesan-dikirim')->not->toContain('pesan-dibaca');

        // Sampai penutup sebelum pesannya dibaca belum dihitung selesai.
        ($this->kirim)($a->siswa, 'langkah', ['langkah' => 'penutup']);
        expect(($this->status)($a)->tur_selesai_at)->toBeNull();

        ($this->sebagai)($a->siswa)->get('/siswa/pesan')->assertOk()->assertSee('data-tour="pesan-kaprog"', false);
        Filament::setCurrentPanel('student');
        Livewire::test(Pesan::class)->call('tandaiDibaca', FollowUpMessage::query()->sole()->id);
        ($this->kirim)($a->siswa, 'langkah', ['langkah' => 'penutup'])->assertJson(['langkah' => 'penutup']);
        expect(($this->status)($a)->tur_selesai_at)->not->toBeNull()->and(($this->status)($a)->tur_bab)->toBe('penutup');

        ($this->kirim)($a->siswa, 'tutup')->assertJson(['status' => 'selesai', 'langkah' => null]);
    });

    it('mengenali barang yang lolos pemeriksaan dan pengajuan yang ditolak', function () {
        $a = ($this->ruang)();
        ($this->kirim)($a->siswa, 'mulai');
        $unit = ($this->unit)();
        $pinjaman = ($this->ajukan)($a, $unit);
        $item = $pinjaman->items()->sole();
        $this->actingAs($a->toolman);
        $this->alur->approve($pinjaman, $a->toolman, [$item->id => $unit->id], now()->addHours(3));
        $this->alur->checkout($pinjaman, $a->toolman);
        $this->alur->receive($pinjaman, $a->toolman, [$item->id]);
        $this->alur->inspect($item, $a->toolman, InspectionResult::Passed, ConditionStatus::Good);
        expect(($this->fakta)($a))->toContain('lolos');

        // Mengulang tur memulai cerita dengan pengajuan baru.
        ($this->kirim)($a->siswa, 'mulai')->assertJson(['langkah' => 'buka-katalog', 'fakta' => []]);
        $kedua = ($this->ajukan)($a);
        $this->actingAs($a->toolman);
        $this->alur->reject($kedua, $a->toolman, 'dipakai kelas lain');
        expect(($this->fakta)($a))->toBe(['diajukan', 'ditolak'])->and(($this->status)($a)->tur_pinjaman_id)->toBe($kedua->id);
    });

    it('mengenali unit yang habis diambil ruang lain, dan tidak menyarankan barang yang sudah ditunggu', function () {
        $a = ($this->ruang)();
        $b = ($this->ruang)('10.0.0.2');
        $unit = ($this->unit)();
        // Sisakan satu unit untuk barang ini.
        Asset::query()->where('catalog_item_id', $unit->catalog_item_id)->whereKeyNot($unit->id)->update(['operational_status' => OperationalStatus::Maintenance]);
        ($this->kirim)($a->siswa, 'mulai');
        ($this->ajukan)($a, $unit);

        ($this->sebagai)($b->siswa);
        $teks = collect(TurDemo::data('siswa', ($this->status)($b), null)['langkah'])->firstWhere('id', 'cari-pinjam')['teks'];
        expect($teks)->not->toContain(e($unit->catalogItem->name));

        $milikB = ($this->ajukan)($b, $unit);
        $this->actingAs($a->toolman);
        expect(($this->fakta)($a))->toBe(['diajukan']);
        $this->actingAs($b->toolman);
        $this->alur->approve($milikB, $b->toolman, [$milikB->items()->sole()->id => $unit->id], now()->addHours(3));
        $this->actingAs($a->toolman);
        expect(($this->fakta)($a))->toBe(['diajukan', 'kehabisan']);
    });

    it('melewati bab, keluar, dan melanjutkan', function () {
        $a = ($this->ruang)();
        ($this->kirim)($a->siswa, 'mulai');
        ($this->kirim)($a->siswa, 'lewati')->assertJson(['status' => 'jalan', 'langkah' => 'lonceng']);
        ($this->kirim)($a->toolman, 'keluar')->assertJson(['status' => 'keluar', 'langkah' => 'lonceng']);

        // Di luar tur, pengajuan tidak dicatat sebagai tokoh cerita, dan langkah tidak berubah.
        ($this->ajukan)($a);
        ($this->kirim)($a->siswa, 'langkah', ['langkah' => 'periksa'])->assertJson(['langkah' => 'lonceng', 'fakta' => []]);
        $this->withCookie(RuangDemo::COOKIE, (string) $a->id)->post('/demo/peran/kaprog')->assertRedirect(url('/admin/ringkasan'));

        ($this->kirim)($a->kaprog, 'lanjutkan')->assertJson(['status' => 'jalan', 'langkah' => 'lonceng']);
        foreach (range(1, 8) as $_) {
            ($this->kirim)($a->siswa, 'lewati');
        }
        expect(($this->status)($a))->tur_langkah->toBe('penutup')->tur_bab->toBe('penutup')->tur_selesai_at->toBeNull();

        // Mengulang tidak menghapus bab terjauh.
        ($this->kirim)($a->siswa, 'mulai');
        expect(($this->status)($a)->tur_bab)->toBe('penutup');
    });

    it('menolak status tur dari akun biasa, tamu, dan masukan yang tidak sah', function () {
        $a = ($this->ruang)();
        auth()->logout();
        $this->postJson('/demo/tur', ['aksi' => 'mulai'])->assertUnauthorized();
        $this->actingAs(User::withoutGlobalScopes()->firstWhere('username', 'toolman'))->postJson('/demo/tur', ['aksi' => 'mulai'])->assertForbidden();

        ($this->kirim)($a->siswa, 'hapus')->assertUnprocessable();
        ($this->kirim)($a->siswa, 'langkah')->assertUnprocessable();
        ($this->kirim)($a->siswa, 'mulai');
        ($this->kirim)($a->siswa, 'langkah', ['langkah' => 'tidak-ada'])->assertOk()->assertJson(['langkah' => 'buka-katalog']);
        ($this->kirim)($a->siswa, 'tutup')->assertJson(['status' => 'jalan']);
    });

    it('menaruh petunjuk dan tombol tur di jendela aksi milik tur', function () {
        $a = ($this->ruang)();
        ($this->kirim)($a->siswa, 'mulai');
        ($this->sebagai)($a->siswa);
        Filament::setCurrentPanel('student');
        Filament::bootCurrentPanel();
        $aksi = Livewire::test(Katalog::class)->call('tambah', ($this->unit)()->catalog_item_id)->mountAction('ajukan')->instance()->getMountedAction();
        $isi = FilamentView::renderHook(ActionsRenderHook::MODAL_CUSTOM_CONTENT_BEFORE, data: ['action' => $aksi])->toHtml();
        expect($aksi->getExtraModalWindowAttributes())->toBe(['data-tour' => 'jendela-ajukan'])
            ->and($isi)->toContain('data-tur-petunjuk="jendela-ajukan"')->toContain('Lewati bab ini')->toContain('Keluar dari tur');

        $milikTur = ($this->ajukan)($a);
        $lain = ($this->ajukan)($a, Asset::query()->allocatable()->whereIn('catalog_item_id', CatalogItem::query()->listed(new User)->select('id'))->where('catalog_item_id', '!=', $milikTur->items()->sole()->catalog_item_id)->firstOrFail());
        ($this->sebagai)($a->toolman);
        Filament::setCurrentPanel('admin');
        $jendela = fn (Borrowing $satu): array => Livewire::test(AntreanPersetujuan::class)->mountTableAction('tinjau', $satu)->instance()->getMountedAction()->getExtraModalWindowAttributes();
        expect($jendela($milikTur))->toBe(['data-tour' => 'jendela-tinjau'])->and($jendela($lain))->toBe([]);
    });

    it('menandai Periksa milik tur satu kali, juga bila unitnya lebih dari satu', function () {
        $a = ($this->ruang)();
        ($this->kirim)($a->siswa, 'mulai');
        ($this->sebagai)($a->siswa);
        $alur = app(BorrowingWorkflow::class);
        $kartu = app(LoanGroups::class)->cards(auth()->user())->first(fn (KartuPinjam $kartu): bool => $kartu->tersedia() > 1 && $kartu->batas > 1);
        $pinjaman = $alur->request($a->siswa, 'Praktik', now()->addDay(), [$kartu->id() => 2]);
        $unit = Asset::query()->allocatable()->whereIn('catalog_item_id', $kartu->jenis->modelKeys())->take(2)->pluck('id');
        ($this->sebagai)($a->toolman);
        $alur->approve($pinjaman, $a->toolman, $pinjaman->items()->pluck('id')->combine($unit)->all(), now()->addDay());
        $alur->checkout($pinjaman, $a->toolman);
        $alur->receive($pinjaman, $a->toolman, $pinjaman->items()->pluck('id')->all());

        Filament::setCurrentPanel('admin');
        $layar = Livewire::test(AntreanPemeriksaan::class);
        expect(substr_count($layar->html(), 'data-tour="aksi-periksa"'))->toBe(1)
            ->and($layar->mountTableAction('periksa', $pinjaman)->instance()->getMountedAction()->getExtraModalWindowAttributes())->toBe(['data-tour' => 'jendela-periksa']);
    });

    it('menyebut barang yang sedang tersedia sebagai contoh', function () {
        $a = ($this->ruang)();
        ($this->sebagai)($a->siswa);
        $teks = fn (): string => collect(TurDemo::data('siswa', ($this->status)($a), null)['langkah'])->firstWhere('id', 'cari-pinjam')['teks'];
        $contoh = app(LoanGroups::class)->cards(auth()->user())->filter(fn (KartuPinjam $kartu): bool => $kartu->tersedia() > 0)
            ->first(fn (KartuPinjam $kartu): bool => str_contains($teks(), 'misalnya '.e($kartu->nama).'.'));

        expect($contoh)->not->toBeNull()->and($teks())->not->toContain('{barang}');
        // Nama itu diketik siswa di kotak cari, jadi harus ditemukan.
        Filament::setCurrentPanel('student');
        expect(Livewire::test(Katalog::class)->set('cari', $contoh->nama)->viewData('barang')->pluck('nama')->all())->toContain($contoh->nama);

        // Semua unit dipakai ruang lain: tur mengatakannya, bukan menyebut barang yang tidak bisa dipinjam.
        Asset::query()->update(['operational_status' => OperationalStatus::Borrowed]);
        expect($teks())->toContain('Semua barang contoh sedang dipakai pengunjung lain');
    });

    it('mencatat bab terakhir dan selesai atau tidaknya tur di survei', function () {
        $a = ($this->ruang)();
        ($this->kirim)($a->siswa, 'mulai');
        ($this->kirim)($a->siswa, 'lewati');
        Filament::setCurrentPanel('student');
        ($this->sebagai)($a->siswa);
        Livewire::test(IsiSurveiSiswa::class)->call('kirim', [
            'persetujuan' => 'Bersedia', 'nama' => 'Rina', 'aktivitas' => 'Sekolah', 'jenjang' => 'SMK',
            'sekolah' => 'SMKN 1 Katapang', 'kelas' => 'XI TKJ 1', 'perangkat' => 'HP', 'hasil' => 'Berhasil coba sendiri',
            'bingung' => 'Tidak ada', 'kemudahan1' => 4, 'kemudahan2' => 2, 'kemudahan3' => 5, 'kemudahan4' => 1,
            'manfaat1' => 5, 'manfaat2' => 4, 'manfaat3' => 4, 'manfaat4' => 3, 'manfaat5' => 5, 'manfaat6' => 4, 'kritik_saran' => 'Jelas.',
        ], '')->assertReturned(['ok' => true]);

        $respons = SurveyResponse::sole();
        expect($respons->tur_bab)->toBe('setujui')->and($respons->tur_selesai)->toBeFalse()
            ->and(array_slice(EksporSurvei::baris($respons), -2))->toBe(['setujui', 'tidak'])
            ->and(view('filament.survei.masukan-detail', ['respons' => $respons])->render())->toContain('Tidak selesai, bab terakhir: Toolman menyetujui dan menyerahkan');
    })->group('survei-aktif');

    it('menulis data tur tanpa tag yang bisa menutup elemen script', function () {
        $a = ($this->ruang)();
        config(['pikat-demo.tur.0.langkah.0.teks' => 'Buka </script><script>alert(1)</script> [Katalog].']);

        ($this->sebagai)($a->siswa)->get('/siswa/katalog')->assertOk()->assertDontSee('</script><script>alert(1)', false);
        expect(collect(TurDemo::data('siswa', ($this->status)($a), null)['langkah'])->first()['teks'])
            ->toBe('Buka &lt;/script&gt;&lt;script&gt;alert(1)&lt;/script&gt; <span class="pikat-misi-chip">Katalog</span>.');
    });
})->group('ruang-demo');

describe('konfigurasi', function () {
    it('menyusun tujuh bab dengan langkah yang konsisten', function () {
        $bab = TurRuang::bab();
        $ids = array_column(semuaLangkah(), 'id');
        $fakta = ['diajukan', 'permintaan-diajukan', 'ditolak', 'kehabisan', 'disetujui', 'diserahkan', 'diterima', 'diperiksa', 'lolos', 'diteruskan', 'pesan-dikirim', 'pesan-dibaca'];

        expect($bab->pluck('id')->all())->toBe(['ajukan', 'setujui', 'dipinjam', 'periksa', 'tindak-lanjut', 'pesan', 'penutup'])
            ->and($bab->pluck('peran')->all())->toBe(['siswa', 'toolman', 'siswa', 'toolman', 'kaprog', 'siswa', null])
            ->and($ids)->toHaveCount(count(array_unique($ids)));

        foreach ($bab->where('peran', '!=', null) as $nomor => $satu) {
            $halaman = TurDemo::halaman($satu['peran']);
            expect($satu['kartu'])->toHaveKeys(['judul', 'teks']);

            if (isset($satu['butuh'])) {
                expect($fakta)->toContain($satu['butuh']['fakta'])->and($bab->search(fn ($lain) => $lain['id'] === $satu['butuh']['kembali']))->toBeLessThan($nomor);
            }

            expect(array_diff(array_column($satu['buntu'] ?? [], 'fakta'), $fakta))->toBe([]);

            foreach ($satu['langkah'] as $langkah) {
                expect($langkah)->toHaveKeys(['id', 'sasaran', 'judul', 'teks', 'maju'])
                    ->and([...PENANDA_TUR, 'lonceng'])->toContain($langkah['sasaran'])
                    ->and(array_diff($langkah['lewat'] ?? [], $fakta))->toBe([]);

                if (isset($langkah['halaman'])) {
                    expect($halaman)->toHaveKey($langkah['halaman']);
                }

                if (isset($langkah['kembali'])) {
                    // Mundur hanya di dalam bab yang sama.
                    expect(array_column($satu['langkah'], 'id'))->toContain($langkah['kembali']);
                }

                if ($langkah['maju'] !== 'lanjut') {
                    expect(array_keys($langkah['maju']))->toHaveCount(1)
                        ->and(['halaman', 'muncul', 'isi', 'aktif', 'fakta'])->toContain(array_key_first($langkah['maju']));
                }

                // Jendela yang mengirim transaksi menunggu faktanya, bukan tertutupnya jendela, dan bisa mundur bila dibatalkan.
                if ($langkah['jendela'] ?? false) {
                    expect($langkah)->toHaveKeys(['syarat', 'kembali'])->and($fakta)->toContain($langkah['maju']['fakta'] ?? null);
                }
            }
        }
    });

    it('mencentang setiap misi satu kali, kecuali mencabut sanksi yang tidak ada di ruang baru', function () {
        $perPeran = TurRuang::bab()->where('peran', '!=', null)->groupBy('peran')
            ->map(fn ($bab) => $bab->flatMap(fn (array $satu) => array_column($satu['langkah'], 'misi'))->sort()->values()->all());

        expect($perPeran->all())->toBe(['siswa' => [0, 1, 2, 3, 4], 'toolman' => [0, 2, 3, 4, 5], 'kaprog' => [0, 1, 2, 3]]);
    });

    it('menaruh setiap penanda tur di kode aplikasi', function () {
        $kode = collect([app_path(), resource_path('views')])
            ->flatMap(fn (string $folder) => iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS))))
            ->filter(fn (SplFileInfo $berkas) => str_ends_with($berkas->getFilename(), '.php'))
            ->map(fn (SplFileInfo $berkas) => file_get_contents($berkas->getPathname()))
            ->implode("\n");

        foreach (PENANDA_TUR as $penanda) {
            expect($kode)->toContain("'{$penanda}'");
        }
        expect(array_diff(array_column(semuaLangkah(), 'sasaran'), [...PENANDA_TUR, 'lonceng']))->toBe([]);
    });

    it('menjalankan tur tanpa timer dan tanpa localStorage untuk statusnya', function () {
        $js = file_get_contents(resource_path('js/pikat-tur.js'));

        expect($js)->toContain("from 'driver.js'")->toContain("from 'gsap'")->toContain('prefers-reduced-motion')->toContain('data.simpan')
            ->not->toContain('setTimeout')->not->toContain('setInterval')->not->toContain('localStorage.setItem')->not->toContain('http');
    });
});
