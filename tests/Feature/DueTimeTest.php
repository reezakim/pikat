<?php

use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Filament\Admin\Widgets\AntreanPersetujuan;
use App\Filament\Student\Pages\Katalog;
use App\Filament\Support\IsianTenggat;
use App\Models\Asset;
use App\Models\Borrowing;
use App\Models\User;
use App\Services\BorrowingWorkflow;
use App\Support\Waktu;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

function wib(string $time): CarbonImmutable
{
    return CarbonImmutable::parse($time, 'Asia/Jakarta');
}

beforeEach(function () {
    $this->travelTo(wib('2026-12-01 14:37:22'));
    $this->asset = Asset::factory()->create();
    $this->student = User::factory()->create(['class_name' => 'XI TKJ 1']);
    $this->toolman = User::factory()->role(RoleName::Toolman)->create();

    $this->formulir = function () {
        Filament::setCurrentPanel('student');
        $this->actingAs($this->student);

        return Livewire::test(Katalog::class)->call('tambah', $this->asset->catalog_item_id)->mountAction('ajukan');
    };
    $this->tombol = fn (string $name, string $field = 'requested_due_at'): TestAction => TestAction::make($name)->schemaComponent($field);
    // Isian mentah di browser, jadi dalam WIB.
    $this->isian = 'mountedActions.0.data.requested_due_at';
});

it('membulatkan ke atas ke kelipatan 5 menit', function (string $masukan, string $hasil) {
    $bulat = Waktu::bulatkan(wib($masukan));

    expect($bulat->format('Y-m-d H:i:s.u'))->toBe($hasil.'.000000')
        ->and($bulat->getTimezone()->getName())->toBe('Asia/Jakarta')
        ->and($bulat->greaterThanOrEqualTo(wib($masukan)))->toBeTrue();
})->with([
    'biasa' => ['2026-12-01 14:37:22', '2026-12-01 14:40:00'],
    'tepat kelipatan' => ['2026-12-01 14:40:00', '2026-12-01 14:40:00'],
    'lewat satu detik' => ['2026-12-01 14:40:01', '2026-12-01 14:45:00'],
    'lewat pecahan detik' => ['2026-12-01 14:40:00.500000', '2026-12-01 14:45:00'],
    'lintas jam' => ['2026-12-01 14:56:00', '2026-12-01 15:00:00'],
    'lintas hari' => ['2026-12-01 23:58:00', '2026-12-02 00:00:00'],
    'lintas tahun' => ['2026-12-31 23:59:59', '2027-01-01 00:00:00'],
]);

it('tidak pernah membulatkan ke masa lalu', function () {
    foreach (range(0, 600, 7) as $detik) {
        $waktu = wib('2026-12-01 23:55:00')->addSeconds($detik);
        $selisih = Waktu::bulatkan($waktu)->getTimestamp() - $waktu->getTimestamp();
        expect($selisih)->toBeGreaterThanOrEqual(0)->toBeLessThan(300);
    }
});

it('memakai jam server dalam WIB walau masukan UTC', function () {
    expect(Waktu::bulatkan()->format('Y-m-d H:i'))->toBe('2026-12-01 14:40')
        ->and(Waktu::bulatkan(CarbonImmutable::parse('2026-12-01 16:58:00', 'UTC'))->format('Y-m-d H:i'))->toBe('2026-12-02 00:00');
});

it('menulis durasi dalam kata', function (string $sampai, string $teks) {
    expect(Waktu::durasi(wib($sampai), wib('2026-12-01 12:00:00')))->toBe($teks);
})->with([
    ['2026-12-01 15:00:00', '3 jam'],
    ['2026-12-01 12:30:00', '30 menit'],
    ['2026-12-01 13:30:00', '1 jam 30 menit'],
    ['2026-12-02 12:00:00', '1 hari'],
    ['2026-12-03 14:05:00', '2 hari 2 jam 5 menit'],
    ['2026-12-01 12:00:10', 'kurang dari 1 menit'],
    ['2026-12-01 11:00:00', '1 jam'],
]);

it('menulis kalimat ringkasan', function () {
    $this->travelTo(wib('2026-12-01 12:00:00'));

    expect(IsianTenggat::ringkasan(wib('2026-12-01 15:00:00')))->toBe('Dikembalikan Selasa, 1 Des 2026 pukul 15.00 WIB (3 jam dari sekarang).')
        ->and(IsianTenggat::ringkasan(wib('2026-12-01 11:00:00')))->toContain('sudah lewat')
        ->and(IsianTenggat::ringkasan(null))->toContain('Belum diisi');
});

it('mengisi Sekarang dalam WIB yang dibulatkan', function () {
    ($this->formulir)()
        ->assertSet($this->isian, null)
        ->mountAction(($this->tombol)('sekarang'))
        ->assertSet($this->isian, '2026-12-01 14:40:00');
});

it('mengisi Sekarang lintas hari', function () {
    $this->travelTo(wib('2026-12-01 23:58:00'));

    ($this->formulir)()
        ->mountAction(($this->tombol)('sekarang'))
        ->assertSet($this->isian, '2026-12-02 00:00:00');
});

it('menambah ke nilai yang ada dan bisa ditekan berulang', function () {
    ($this->formulir)()
        ->fillForm(['requested_due_at' => '2026-12-01 16:10'])
        ->mountAction(($this->tombol)('tambahSetengahJam'))
        ->assertSet($this->isian, '2026-12-01 16:40:00')
        ->mountAction(($this->tombol)('tambahSatuJam'))
        ->mountAction(($this->tombol)('tambahSatuJam'))
        ->assertSet($this->isian, '2026-12-01 18:40:00');
});

it('memulai dari Sekarang bila kosong', function (string $tombol, string $hasil) {
    ($this->formulir)()
        ->mountAction(($this->tombol)($tombol))
        ->assertSet($this->isian, $hasil);
})->with([
    ['tambahSatuJam', '2026-12-01 15:40:00'],
    ['tambahSetengahJam', '2026-12-01 15:10:00'],
]);

it('menyimpan UTC dan menampilkan WIB', function () {
    ($this->formulir)()
        ->fillForm(['purpose' => 'Praktik'])
        ->mountAction(($this->tombol)('tambahSatuJam'))
        ->callMountedAction()
        ->assertHasNoFormErrors();

    $borrowing = Borrowing::sole();
    expect(DB::table('borrowings')->value('requested_due_at'))->toBe('2026-12-01 08:40:00')
        ->and(Waktu::tampil($borrowing->requested_due_at))->toContain('1 Des 2026 15.40 WIB');
});

it('memakai isian yang sama saat Toolman menyetujui', function () {
    $borrowing = app(BorrowingWorkflow::class)
        ->request($this->student, 'Praktik', wib('2026-12-01 16:00:00')->utc(), [$this->asset->catalog_item_id => 1]);
    $item = $borrowing->items()->first();

    Filament::setCurrentPanel('admin');
    $this->actingAs($this->toolman);
    Livewire::test(AntreanPersetujuan::class)
        ->mountAction(TestAction::make('tinjau')->table($borrowing))
        ->assertSet('mountedActions.0.data.approved_due_at', '2026-12-01 16:00:00')
        ->mountAction(($this->tombol)('tambahSetengahJam', 'approved_due_at'))
        ->assertSet('mountedActions.0.data.approved_due_at', '2026-12-01 16:30:00')
        ->fillForm(["unit_{$item->id}" => [$this->asset->id]])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect(DB::table('borrowings')->value('approved_due_at'))->toBe('2026-12-01 09:30:00');
});

it('tetap menolak tenggat di masa lalu di formulir dan di layanan', function (string $tenggat) {
    ($this->formulir)()
        ->fillForm(['purpose' => 'Praktik', 'requested_due_at' => $tenggat])
        ->callMountedAction()
        ->assertHasFormErrors(['requested_due_at']);

    expect(fn () => app(BorrowingWorkflow::class)->request($this->student, 'Praktik', wib($tenggat)->utc(), [$this->asset->catalog_item_id => 1]))
        ->toThrow(WorkflowException::class, 'setelah waktu sekarang');
    expect(Borrowing::count())->toBe(0);
})->with([
    'satu menit lalu' => ['2026-12-01 14:36'],
    'satu jam lalu, dalam selisih WIB dan UTC' => ['2026-12-01 13:37'],
    'kemarin' => ['2026-11-30 14:37'],
]);

it('mewajibkan tenggat diisi', function () {
    ($this->formulir)()
        ->fillForm(['purpose' => 'Praktik'])
        ->callMountedAction()
        ->assertHasFormErrors(['requested_due_at' => 'required']);
});
