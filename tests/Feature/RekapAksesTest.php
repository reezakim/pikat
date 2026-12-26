<?php

use App\Enums\RoleName;
use App\Filament\Admin\Resources\AssetResource;
use App\Filament\Admin\Resources\AssetResource\Pages\ManageAssets;
use App\Filament\Admin\Resources\LocationResource\Pages\ManageLocations;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Location;
use App\Models\RekapPenandaTangan;
use App\Models\User;
use App\Services\PenandaTanganRekap;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

/** Siapa yang boleh mengunduh rekap dan mengatur penanda tangannya. */
beforeEach(function () {
    $this->travelTo('2026-12-26 03:00:00');
    $this->ruang = Location::factory()->create(['name' => 'R.Toolman']);
    Asset::factory()->create(['location_id' => $this->ruang->id]);
    $this->masuk = function (RoleName $peran): User {
        $this->actingAs($user = User::factory()->role($peran)->create());
        Filament::setCurrentPanel('admin');

        return $user;
    };
    $this->isian = [
        'kepala_sekolah' => ['nama' => 'Budi Karangan, M.Pd.', 'nip' => '12345678 901234 5 678'],
        'waka_sarpras' => ['nama' => null, 'nip' => null],
        'kepala_unit_kerja' => ['nama' => null, 'nip' => null],
    ];
});

it('mengizinkan semua petugas mengunduh semua ruangan atau satu ruangan', function (RoleName $peran) {
    ($this->masuk)($peran);

    Livewire::test(ManageAssets::class)->callAction('rekapKirKia', ['lokasi' => 'semua'])
        ->assertHasNoActionErrors()->assertFileDownloaded('rekap-kir-kia-semua-20261226.xlsx');
    Livewire::test(ManageAssets::class)->callAction('rekapKirKia', ['lokasi' => $this->ruang->id])
        ->assertHasNoActionErrors()->assertFileDownloaded('rekap-kir-kia-toolman-20261226.xlsx');
})->with([RoleName::Toolman, RoleName::Kaprog, RoleName::Admin]);

it('menolak siswa dan tamu', function () {
    $this->get(AssetResource::getUrl(panel: 'admin'))->assertRedirect();

    ($this->masuk)(RoleName::Student);
    Livewire::test(ManageAssets::class)->assertForbidden();
});

it('menolak lokasi yang tidak ada atau tidak berisi aset', function () {
    ($this->masuk)(RoleName::Toolman);
    $kosong = Location::factory()->create();

    foreach ([999999, $kosong->id, "{$this->ruang->id} or 1=1", null] as $lokasi) {
        Livewire::test(ManageAssets::class)->callAction('rekapKirKia', ['lokasi' => $lokasi])
            ->assertHasActionErrors(['lokasi'])->assertNoFileDownloaded();
    }
});

it('memilih lokasi dari tab yang terbuka', function () {
    ($this->masuk)(RoleName::Toolman);
    $induk = Location::factory()->create(['name' => 'Area TKJ']);

    Livewire::test(ManageAssets::class)->mountAction('rekapKirKia')->assertActionDataSet(['lokasi' => 'semua']);
    Livewire::test(ManageAssets::class)->set('activeTab', "lokasi-{$this->ruang->id}")
        ->mountAction('rekapKirKia')->assertActionDataSet(['lokasi' => $this->ruang->id]);
    Livewire::test(ManageAssets::class)->set('activeTab', "lokasi-{$induk->id}")
        ->mountAction('rekapKirKia')->assertActionDataSet(['lokasi' => 'semua']);
});

it('menyimpan penanda tangan tanpa spasi di NIP dan mencatatnya tanpa angka NIP', function (RoleName $peran) {
    $user = ($this->masuk)($peran);

    Livewire::test(ManageAssets::class)->callAction('aturPenandaTangan', $this->isian)->assertHasNoActionErrors();

    expect(RekapPenandaTangan::semua()['kepala_sekolah'])->toBe(['nama' => 'Budi Karangan, M.Pd.', 'nip' => '123456789012345678']);
    $log = AuditLog::query()->where('action', 'rekap.signer_updated')->sole();
    expect($log->user_id)->toBe($user->id)
        ->and($log->after_data)->toEqual(['peran' => 'kepala_sekolah', 'nama' => 'Budi Karangan, M.Pd.', 'nip_diubah' => true])
        ->and(json_encode($log->getAttributes()))->not->toContain('123456789012345678');

    // Disimpan ulang tanpa perubahan: tidak ada catatan baru.
    Livewire::test(ManageAssets::class)->callAction('aturPenandaTangan', $this->isian);
    expect(AuditLog::query()->where('action', 'rekap.signer_updated')->count())->toBe(1);
})->with([RoleName::Toolman, RoleName::Admin]);

it('menolak NIP yang bukan 18 angka', function (string $nip) {
    ($this->masuk)(RoleName::Toolman);
    $this->isian['kepala_sekolah']['nip'] = $nip;

    Livewire::test(ManageAssets::class)->callAction('aturPenandaTangan', $this->isian)->assertHasActionErrors(['kepala_sekolah.nip']);
    expect(RekapPenandaTangan::query()->count())->toBe(0);
})->with(['12345', '1234567890123456789', '12345678901234567X']);

it('tidak mengizinkan Kaprog dan akun ruang demo mengubah penanda tangan', function () {
    $kaprog = ($this->masuk)(RoleName::Kaprog);
    Livewire::test(ManageAssets::class)->assertActionHidden('aturPenandaTangan')->assertActionVisible('rekapKirKia');

    $demo = User::factory()->role(RoleName::Toolman)->create();
    $demo->demo_room_id = 1;
    $siswa = User::factory()->role(RoleName::Student)->create();

    foreach ([$kaprog, $demo, $siswa] as $user) {
        expect(fn () => app(PenandaTanganRekap::class)->simpan($this->isian, $user))->toThrow(AuthorizationException::class);
    }
    expect(RekapPenandaTangan::query()->count())->toBe(0);
});

it('menyimpan data rekap lewat form Lokasi', function () {
    ($this->masuk)(RoleName::Toolman);

    Livewire::test(ManageLocations::class)
        ->callAction(TestAction::make('edit')->table($this->ruang), ['nama_resmi' => 'Ruang Alat', 'nama_area' => null, 'luas_area' => '8 x 9 meter'])
        ->assertHasNoActionErrors();

    expect($this->ruang->refresh()->only(['nama_resmi', 'nama_area', 'luas_area']))
        ->toBe(['nama_resmi' => 'Ruang Alat', 'nama_area' => null, 'luas_area' => '8 x 9 meter']);
});
