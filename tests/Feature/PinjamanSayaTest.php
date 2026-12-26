<?php

use App\Enums\BorrowingStatus;
use App\Enums\ConditionStatus;
use App\Enums\InspectionResult;
use App\Enums\RoleName;
use App\Filament\Student\Pages\Katalog;
use App\Filament\Student\Pages\PinjamanSaya;
use App\Models\Asset;
use App\Models\Borrowing;
use App\Models\BorrowingComponent;
use App\Models\CatalogItem;
use App\Models\FollowUp;
use App\Models\User;
use App\Services\BorrowingWorkflow;
use App\Services\FollowUps;
use App\Services\LoanComponents;
use App\Services\SanctionService;
use App\Support\Kelengkapan;
use App\Support\StatusSiswa;
use App\Support\UnitSiswa;
use Filament\Facades\Filament;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/** P42-B: siswa langsung tahu ada apa, barang mana, dan harus melakukan apa. */
beforeEach(function () {
    // 09.00 WIB. now() memakai UTC, jadi 15.00 WIB ditulis 08.00.
    $this->travelTo(now('Asia/Jakarta')->setDate(2026, 12, 1)->setTime(9, 0));
    $this->flow = app(BorrowingWorkflow::class);
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();
    $this->student = User::factory()->create();

    $this->jenis = function (string $nama, int $unit, ?array $kelengkapan): CatalogItem {
        $jenis = CatalogItem::factory()->create(['name' => $nama, 'kelengkapan' => $kelengkapan]);
        Asset::factory()->count($unit)->for($jenis, 'catalogItem')->create();

        return $jenis;
    };
    $adaptor = [['nama' => 'Adaptor', 'jumlah' => 1]];
    $this->switch = ($this->jenis)('Switch', 8, $adaptor);
    $this->tester = ($this->jenis)('LAN Tester', 4, [['nama' => 'Unit utama', 'jumlah' => 1], ['nama' => 'Unit remote', 'jumlah' => 1]]);
    $this->tang = ($this->jenis)('Tang', 4, []);

    $this->ajukan = fn (array $isi, ?User $siswa = null): Borrowing => $this->flow->request($siswa ?? $this->student, 'Praktik', now()->addHours(6), $isi);
    $this->setujui = function (Borrowing $pinjaman, ?int $jumlah = null): Borrowing {
        $unit = [];
        foreach ($pinjaman->items()->orderBy('id')->get()->take($jumlah ?? 99) as $item) {
            $unit[$item->id] = Asset::query()->allocatable()->where('catalog_item_id', $item->catalog_item_id)->whereNotIn('id', $unit)->orderBy('id')->value('id');
        }

        return $this->flow->approve($pinjaman, $this->toolman, $unit, now()->setTime(8, 0));
    };
    $this->serahkan = fn (array $isi, ?User $siswa = null, array $kelengkapan = []): Borrowing => $this->flow->checkout(($this->setujui)(($this->ajukan)($isi, $siswa)), $this->toolman, null, $kelengkapan);
    /** Menerima unit ke-N, dengan hasil kelengkapan menurut nomor unitnya. Selain itu lengkap. */
    $this->terima = function (Borrowing $pinjaman, ?array $urutan = null, array $hasil = []): Borrowing {
        $items = $pinjaman->items()->with('components')->orderBy('id')->get();
        $pilih = $urutan === null ? $items : $items->only(array_map(fn (int $i): int => $items[$i]->id, $urutan));
        $isi = [];
        foreach ($items as $i => $item) {
            foreach ($item->components as $satu) {
                $isi[$satu->id] = ['status' => $hasil[$i] ?? 'matched', 'catatan' => 'Retak'];
            }
        }

        return $this->flow->receive($pinjaman, $this->toolman, $pilih->modelKeys(), array_intersect_key($isi, array_flip($pilih->flatMap->components->pluck('id')->all())));
    };
    $this->muat = fn (Borrowing $pinjaman): Borrowing => Borrowing::with(['items.catalogItem', 'items.asset.photo', 'items.asset.catalogItem.coverPhoto', 'items.components', 'items.followUp', 'extensions'])->findOrFail($pinjaman->id);
    $this->status = fn (Borrowing $pinjaman): StatusSiswa => StatusSiswa::untuk(($this->muat)($pinjaman));
    $this->layar = function (string $halaman = PinjamanSaya::class, ?User $siswa = null) {
        Filament::setCurrentPanel('student');
        $this->actingAs($siswa ?? $this->student);

        return Livewire::test($halaman);
    };
    /** Isi halaman tanpa apa pun yang ada di dalam lipatan. */
    $this->tanpaLipatan = fn (string $html): string => preg_replace('~<details.*?</details>~s', '', $html);
});

/* Kotak status */

it('menjawab apa yang harus dilakukan siswa di tiap langkah', function () {
    $pinjaman = ($this->ajukan)([$this->switch->id => 3]);
    expect(($this->status)($pinjaman))->judul->toBe('Tunggu persetujuan Toolman')->keterangan->toBe('Kamu belum perlu ke bengkel.')->nada->toBe('tunggu');

    ($this->setujui)($pinjaman);
    expect(($this->status)($pinjaman))->judul->toBe('Ambil barangnya di Toolman')->nada->toBe('jalan');

    $this->flow->checkout($pinjaman, $this->toolman);
    expect(($this->status)($pinjaman))->judul->toBe('Kembalikan sebelum 15.00')->keterangan->toBe('Hari ini, 1 Des, ke Toolman. Bawa 3 adaptornya juga.');

    ($this->terima)($pinjaman, [0]);
    expect(($this->status)($pinjaman))->judul->toBe('2 dari 3 unit belum kembali')->keterangan->toBe('Kembalikan sebelum 15.00. Bawa 2 adaptornya juga.');

    ($this->terima)($pinjaman->fresh(), [1, 2]);
    expect(($this->status)($pinjaman))->judul->toBe('Sudah dikembalikan')->keterangan->toBe('Toolman sedang memeriksa barangnya.');

    $this->flow->inspectMany($pinjaman, $this->toolman, $pinjaman->items()->pluck('id')->all(), ConditionStatus::Good);
    expect(($this->status)($pinjaman))->judul->toBe('Selesai')->nada->toBe('beres');
});

it('menyebut hari bila waktu kembalinya bukan hari ini', function (int $hari, string $judul, string $keterangan) {
    $pinjaman = ($this->serahkan)([$this->tang->id => 1]);
    $pinjaman->update(['approved_due_at' => now()->addDays($hari)->setTime(8, 0)]);

    expect(($this->status)($pinjaman))->judul->toBe($judul)->keterangan->toBe($keterangan);
})->with([
    'besok' => [1, 'Kembalikan Rabu sebelum 15.00', 'Rabu, 2 Des 2026, ke Toolman.'],
    'enam hari lagi' => [6, 'Kembalikan Senin sebelum 15.00', 'Senin, 7 Des 2026, ke Toolman.'],
    'seminggu lagi' => [7, 'Kembalikan 8 Des sebelum 15.00', 'Selasa, 8 Des 2026, ke Toolman.'],
]);

it('menyebut beberapa kelengkapan yang harus ikut dibawa', function (?array $isi, ?string $teks) {
    $jenis = ($this->jenis)('Tablet', 2, $isi);
    $pinjaman = ($this->serahkan)([$jenis->id => 2]);

    expect(($this->status)($pinjaman)->keterangan)->toBe(trim("Hari ini, 1 Des, ke Toolman. {$teks}"));
})->with([
    'dua macam' => [[['nama' => 'Adaptor', 'jumlah' => 1], ['nama' => 'Kabel USB', 'jumlah' => 2]], 'Bawa juga 2 adaptor dan 4 kabel USB.'],
    'singkatan di belakang' => [[['nama' => 'Kabel USB', 'jumlah' => 1]], 'Bawa 2 kabel USB-nya juga.'],
    'tanpa kelengkapan' => [[], null],
    'belum diisi' => [null, null],
]);

it('memakai urutan terlambat, unit belum kembali, kelengkapan kurang, lalu tindak lanjut', function () {
    $pinjaman = ($this->serahkan)([$this->switch->id => 3]);
    ($this->terima)($pinjaman, [0, 1], [0 => 'pending_verification']);
    $this->flow->inspect($pinjaman->items()->orderBy('id')->get()[1], $this->toolman, InspectionResult::Damaged, ConditionStatus::Damaged, 'Port rusak');

    expect(($this->status)($pinjaman))->judul->toBe('1 dari 3 unit belum kembali');
    $this->travelTo(now()->setTime(8, 1));
    expect(($this->status)($pinjaman))->judul->toBe('Terlambat. Kembalikan sekarang')->keterangan->toBe('1 dari 3 unit belum kembali. Bawa adaptornya juga.')->nada->toBe('bahaya');

    ($this->terima)($pinjaman->fresh(), [2], [2 => 'damaged']);
    expect(($this->status)($pinjaman))->judul->toBe('1 kelengkapan belum kembali, 1 rusak')->keterangan->toBe('Barangnya sudah diterima Toolman.');

    app(LoanComponents::class)->receiveLate($pinjaman, $this->toolman, BorrowingComponent::query()->unresolved()->pluck('id')->all());
    expect(($this->status)($pinjaman))->judul->toBe('Ada kerusakan yang sedang ditangani');
});

it('menunjukkan ditolak dengan alasannya, dibatalkan, dan tiga langkah Minta', function () {
    $pinjaman = ($this->ajukan)([$this->switch->id => 1]);
    $this->flow->reject($pinjaman, $this->toolman, 'Dipakai ujian');
    expect(($this->status)($pinjaman))->judul->toBe('Ditolak')->keterangan->toBe('Alasan: Dipakai ujian')->nada->toBe('bahaya');

    $pinjaman->update(['status' => BorrowingStatus::Cancelled]);
    expect(($this->status)($pinjaman))->judul->toBe('Dibatalkan')->nada->toBe('netral');

    $minta = (new Borrowing)->forceFill(['type' => 'request'])->setRelation('items', collect());
    $judul = fn (BorrowingStatus $status): array => [($s = StatusSiswa::untuk($minta->forceFill(['status' => $status])))->judul, $s->keterangan];
    expect($judul(BorrowingStatus::PendingApproval))->toBe(['Tunggu persetujuan Toolman', 'Kamu belum perlu ke bengkel.'])
        ->and($judul(BorrowingStatus::Approved))->toBe(['Ambil barangnya di Toolman', 'Barang ini tidak perlu dikembalikan.'])
        ->and($judul(BorrowingStatus::Completed))->toBe(['Selesai', 'Barangnya sudah kamu terima.']);
});

/* Bawa ini ke Toolman */

it('menyebut barang yang harus dibawa, hanya milik siswa itu, sampai semuanya selesai', function () {
    $lain = User::factory()->create();
    ($this->terima)($punyaLain = ($this->serahkan)([$this->switch->id => 1], $lain), null, [0 => 'pending_verification']);
    $pinjaman = ($this->serahkan)([$this->switch->id => 1, $this->tester->id => 1]);
    ($this->terima)($pinjaman, null, [0 => 'pending_verification']);
    $adaptor = BorrowingComponent::query()->unresolved()->whereHas('borrowingItem', fn ($item) => $item->where('borrower_id', $this->student->id))->with('borrowingItem.asset')->sole();
    $nomor = $adaptor->borrowingItem->asset->inventory_number;

    expect(app(SanctionService::class)->state($this->student)->kelengkapan)
        ->toBe([['id' => $adaptor->id, 'jumlah' => 1, 'nama' => 'Adaptor', 'barang' => 'Switch', 'nomor' => $nomor, 'rusak' => false]]);

    foreach ([PinjamanSaya::class, Katalog::class] as $halaman) {
        ($this->layar)($halaman)->assertSeeInOrder(['Bawa 1 barang ini ke Toolman', '1 Adaptor', 'Switch', $nomor, 'Belum bisa pinjam atau minta sampai ini beres.'])
            ->assertDontSee($punyaLain->items()->first()->asset->inventory_number)->assertDontSee('hilang');
    }

    app(LoanComponents::class)->receiveLate($pinjaman, $this->toolman, [$adaptor->id]);
    ($this->layar)()->assertDontSee('ini ke Toolman');
});

it('tidak menyuruh membawa kelengkapan rusak yang sudah ada di Toolman', function () {
    $pinjaman = ($this->serahkan)([$this->switch->id => 2]);
    ($this->terima)($pinjaman, null, [0 => 'damaged', 1 => 'pending_verification']);
    [$rusak, $belum] = $pinjaman->items()->with('asset')->orderBy('id')->get()->map->asset->map->inventory_number->all();

    $blokir = app(SanctionService::class)->state($this->student);
    expect($blokir->judul)->toBe('Bawa 1 barang ini ke Toolman')->and(array_column($blokir->kelengkapan, 'nomor'))->toBe([$belum, $rusak])
        ->and($blokir->pesan)->toBe("Bawa ke Toolman: Adaptor {$belum} ({$pinjaman->transaction_number}). Temui Toolman soal yang rusak: Adaptor {$rusak} ({$pinjaman->transaction_number}). Belum bisa pinjam atau minta sampai ini beres.");
    ($this->layar)()->assertSee('Rusak');

    app(LoanComponents::class)->receiveLate($pinjaman, $this->toolman, BorrowingComponent::where('verification_status', 'pending_verification')->pluck('id')->all());
    expect(app(SanctionService::class)->state($this->student)->judul)->toBe('Temui Toolman, 1 kelengkapan rusak');
});

it('melipat kelengkapan kelima dan seterusnya, dan menghitung buahnya di judul', function () {
    $this->switch->update(['max_per_request' => 7]);
    $pinjaman = ($this->serahkan)([$this->switch->id => 7]);
    ($this->terima)($pinjaman, null, array_fill(0, 7, 'pending_verification'));

    $html = ($this->layar)()->assertSee(['Bawa 7 barang ini ke Toolman', 'Lihat 3 lainnya'])->html();
    expect(substr_count($html, 'class="pikat-bawa-nama"'))->toBe(7)->and(substr_count(($this->tanpaLipatan)($html), 'class="pikat-bawa-nama"'))->toBe(4);

    $kabel = ($this->jenis)('Projector', 1, [['nama' => 'Kabel', 'jumlah' => 3]]);
    $lain = User::factory()->create();
    $satu = ($this->serahkan)([$kabel->id => 1], $lain);
    $this->flow->receive($satu, $this->toolman, $satu->items()->pluck('id')->all(), [$satu->items()->first()->components()->sole()->id => ['status' => 'pending_verification', 'kembali' => 1]]);
    expect(app(SanctionService::class)->state($lain))->judul->toBe('Bawa 2 barang ini ke Toolman')->pesan->toContain('2 Kabel ');
});

/* Daftar unit */

it('menampilkan semua unit dengan satu lencana, yang bermasalah paling atas', function () {
    $pinjaman = ($this->setujui)(($this->ajukan)([$this->switch->id => 5, $this->tang->id => 1]));
    $item = $pinjaman->items()->with('asset')->orderBy('id')->get();
    $this->flow->checkout($pinjaman, $this->toolman, null, [$item[2]->id => [['nama' => 'Adaptor', 'jumlah' => 0]]]);
    $nomor = $item->map(fn ($satu) => $satu->asset->inventory_number);
    $baris = fn (): array => array_map(fn (array $satu): array => [$satu['nama'], $satu['nomor'], $satu['lencana']['teks'] ?? null], UnitSiswa::untuk(($this->muat)($pinjaman)));

    expect(array_column($baris(), 2))->toBe(['4 adaptor', null, 'Tanpa adaptor'])->and($baris()[0][0])->toBe('4x Switch');

    ($this->terima)($pinjaman, [0, 1, 2, 3], [0 => 'pending_verification', 1 => 'damaged']);
    expect($baris())->toBe([
        ['Switch', $nomor[4], 'Belum kembali'], ['Tang', $nomor[5], 'Belum kembali'],
        ['Switch', $nomor[0], 'Adaptor belum'], ['Switch', $nomor[1], 'Adaptor rusak'],
        ['Switch', $nomor[3], 'Lengkap'], ['Switch', $nomor[2], 'Tanpa adaptor'],
    ]);

    ($this->terima)($pinjaman->fresh(), [4, 5]);
    app(LoanComponents::class)->close($pinjaman, $this->toolman, $item[0]->components()->pluck('id')->all(), 'Tidak ketemu');
    app(LoanComponents::class)->receiveLate($pinjaman, $this->toolman, $item[1]->components()->pluck('id')->all());
    $this->flow->inspect($item[3]->fresh(), $this->toolman, InspectionResult::Damaged, ConditionStatus::Damaged, 'Port rusak');
    expect(collect($baris())->pluck(2, 1)->all())->toMatchArray([$nomor[0] => 'Ditutup Toolman', $nomor[2] => 'Tanpa adaptor', $nomor[3] => 'Rusak', $nomor[5] => null])
        ->and($baris()[0][2])->toBe('Rusak');

    ($this->layar)()->assertSee([$nomor[2], 'Tanpa adaptor', 'Ditutup Toolman']);
});

it('memilih ikon dari nama kelengkapan', function (string $nama, Heroicon $ikon) {
    expect(Kelengkapan::ikon($nama))->toBe($ikon);
})->with([
    ['Adaptor', Heroicon::OutlinedBolt], ['charger laptop', Heroicon::OutlinedBolt], ['Kabel USB', Heroicon::OutlinedLink],
    ['Unit utama', Heroicon::OutlinedSignal], ['Unit remote', Heroicon::OutlinedSignal], ['Tas', Heroicon::OutlinedPuzzlePiece],
]);

/* Lipatan */

it('memperlihatkan alasan ditolak, kerusakan, dan pesan Kaprog tanpa membuka lipatan', function () {
    $this->flow->reject(($this->ajukan)([$this->switch->id => 1]), $this->toolman, 'Dipakai ujian');
    $rusak = ($this->serahkan)([$this->tang->id => 1]);
    ($this->terima)($rusak);
    $this->flow->inspect($rusak->items()->first(), $this->toolman, InspectionResult::Damaged, ConditionStatus::Damaged, 'Patah');
    $kasus = app(FollowUps::class)->forward(FollowUp::sole(), $this->toolman, 'Ganti');
    app(FollowUps::class)->sendMessage($kasus, User::factory()->role(RoleName::Kaprog)->create(), 'Temui saya di ruang TKJ');

    $terlihat = ($this->tanpaLipatan)(($this->layar)()->html());
    expect($terlihat)->toContain('Alasan: Dipakai ujian')->toContain('Kaprog sudah menanggapi laporan kerusakan.')->toContain('Temui saya di ruang TKJ')
        ->not->toContain('Praktik');

    // Setelah selesai, kartunya menjadi satu baris, tetapi pesannya tetap terbaca.
    $rusak->update(['status' => BorrowingStatus::Completed]);
    expect(($this->tanpaLipatan)(($this->layar)()->html()))->toContain('Temui saya di ruang TKJ')->not->toContain('class="pikat-kemajuan"');
});

it('menunjukkan kemajuan, persetujuan sebagian, dan tombol tambah waktu di luar lipatan', function () {
    $pinjaman = ($this->setujui)(($this->ajukan)([$this->switch->id => 3]), 2);
    $this->flow->checkout($pinjaman, $this->toolman);

    $html = ($this->layar)()->assertSeeInOrder(['Diajukan, sudah', 'Disetujui 2 dari 3 unit, sudah', 'Dipinjam, sekarang', 'Dikembalikan, belum', 'Selesai, belum'])->html();
    expect(($this->tanpaLipatan)($html))->toContain('Langkah 3 dari 5')->toContain('Disetujui 2 dari 3 unit (Switch: diminta 3, disetujui 2)')->toContain('Ajukan tambah waktu')
        // Polling tidak menutup lipatan yang dibuka siswa.
        ->and(preg_match_all('~<details(?![^>]*wire:ignore\.self)~', $html))->toBe(0);
});

it('tidak menambah kueri per unit', function () {
    $hitung = function (int $jumlah): int {
        $siswa = User::factory()->create();
        ($this->terima)(($this->serahkan)([$this->switch->id => $jumlah], $siswa), null, array_fill(0, $jumlah, 'pending_verification'));
        Filament::setCurrentPanel('student');
        $this->actingAs($siswa);
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(PinjamanSaya::class)->assertSee("Bawa {$jumlah} barang");
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    $hitung(1);
    expect($hitung(5))->toBe($hitung(2));
});
