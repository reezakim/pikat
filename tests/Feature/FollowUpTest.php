<?php

use App\Enums\BorrowingItemStatus;
use App\Enums\BorrowingStatus;
use App\Enums\ConditionStatus;
use App\Enums\FollowUpStatus;
use App\Enums\InspectionResult;
use App\Enums\OperationalStatus;
use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Filament\Admin\Resources\AssetResource\Pages\ManageAssets;
use App\Filament\Admin\Resources\BorrowingResource\Pages\ViewBorrowing;
use App\Filament\Admin\Resources\FollowUpResource\Pages\ListFollowUps;
use App\Filament\Admin\Resources\FollowUpResource\Pages\ViewFollowUp;
use App\Filament\Admin\Resources\UserResource\Pages\ViewUser;
use App\Filament\Admin\Widgets\AntreanRusak;
use App\Filament\Admin\Widgets\RingkasanAset;
use App\Filament\Student\Pages\Pesan;
use App\Filament\Student\Pages\PinjamanSaya;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Borrowing;
use App\Models\CatalogItem;
use App\Models\FollowUp;
use App\Models\FollowUpMessage;
use App\Models\Inspection;
use App\Models\User;
use App\Services\AssetRegistry;
use App\Services\BorrowingWorkflow;
use App\Services\FollowUps;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->flow = app(BorrowingWorkflow::class);
    $this->followUps = app(FollowUps::class);
    $this->registry = app(AssetRegistry::class);
    $this->toolman = User::factory()->role(RoleName::Toolman)->create(['name' => 'Pak Toolman']);
    $this->kaprog = User::factory()->role(RoleName::Kaprog)->create(['name' => 'Bu Kaprog']);
    $this->admin = User::factory()->role(RoleName::Admin)->create();
    $this->student = User::factory()->create(['name' => 'Budi', 'class_name' => 'XI TKJ 1']);
    $this->other = User::factory()->create(['name' => 'Siti', 'class_name' => 'XI TKJ 2']);
    $this->laptop = CatalogItem::factory()->create(['name' => 'Laptop ACER']);
    $this->unit = Asset::factory()->for($this->laptop, 'catalogItem')->create(['condition_status' => ConditionStatus::Fair]);

    $this->rusak = function (?User $student = null, ?Asset $unit = null): FollowUp {
        $student ??= $this->student;
        $unit ??= $this->unit;
        $borrowing = $this->flow->request($student, 'Praktik', now()->addHour(), [$unit->catalog_item_id => 1]);
        $item = $borrowing->items()->first();
        $this->flow->approve($borrowing, $this->toolman, [$item->id => $unit->id], now()->addHour());
        $this->flow->checkout($borrowing, $this->toolman);
        $this->flow->receive($borrowing, $this->toolman, [$item->id]);
        $this->flow->inspect($item, $this->toolman, InspectionResult::Damaged, ConditionStatus::Damaged, 'Engsel patah');

        return FollowUp::where('borrowing_item_id', $item->id)->sole();
    };
    $this->diteruskan = fn (?User $student = null, ?Asset $unit = null): FollowUp => $this->followUps
        ->forward(($this->rusak)($student, $unit), $this->toolman, 'Perlu ganti engsel');
    $this->perbaiki = fn (ConditionStatus $kondisi = ConditionStatus::Good): Asset => $this->registry
        ->update($this->unit, ['condition_status' => $kondisi, 'operational_status' => OperationalStatus::Ready], $this->toolman);
    $this->sebagai = function (User $user, string $panel = 'admin'): void {
        Filament::setCurrentPanel($panel);
        $this->actingAs($user);
    };
});

it('membuat tepat satu kasus open dan menyimpan kondisi saat diserahkan dan saat kembali', function () {
    $kasus = ($this->rusak)();

    expect($kasus->status)->toBe(FollowUpStatus::Open)
        ->and($kasus->checkout_condition)->toBe(ConditionStatus::Fair)
        ->and($kasus->return_condition)->toBe(ConditionStatus::Damaged)
        ->and($kasus->damage_notes)->toBe('Engsel patah')
        ->and($kasus->asset_id)->toBe($this->unit->id)
        ->and($kasus->student_id)->toBe($this->student->id);

    // Aman diulang.
    $this->followUps->open($kasus->borrowingItem, $this->unit->fresh(), $this->toolman, 'lain');
    expect(FollowUp::count())->toBe(1)->and($kasus->fresh()->damage_notes)->toBe('Engsel patah');
});

it('tidak membuat kasus bila hasilnya layak', function () {
    $borrowing = $this->flow->request($this->student, 'Praktik', now()->addHour(), [$this->laptop->id => 1]);
    $item = $borrowing->items()->first();
    $this->flow->approve($borrowing, $this->toolman, [$item->id => $this->unit->id], now()->addHour());
    $this->flow->checkout($borrowing, $this->toolman);
    $this->flow->receive($borrowing, $this->toolman, [$item->id]);
    $this->flow->inspect($item, $this->toolman, InspectionResult::Passed, ConditionStatus::Good);

    expect(FollowUp::count())->toBe(0);
});

it('mengizinkan Toolman meneruskan dari Meja tetapi tidak mengirim pesan atau menutup', function () {
    $kasus = ($this->rusak)();
    ($this->sebagai)($this->toolman);

    Livewire::test(AntreanRusak::class)
        ->assertSee(['Rusak, belum diteruskan (1)', 'Budi', 'Engsel patah'])
        ->callAction(TestAction::make('teruskan')->table($kasus), ['note' => 'Perlu ganti engsel'])
        ->assertHasNoFormErrors();

    expect($kasus->fresh())->status->toBe(FollowUpStatus::Forwarded)->forwarded_by->toBe($this->toolman->id)->forward_note->toBe('Perlu ganti engsel');
    expect($kasus->fresh()->forwarded_at)->not->toBeNull();
    Livewire::test(AntreanRusak::class)->assertSee('Rusak, belum diteruskan (0)');

    expect(fn () => $this->followUps->sendMessage($kasus, $this->toolman, 'Halo'))->toThrow(AuthorizationException::class);
    expect(fn () => $this->followUps->writeOff($kasus, $this->toolman, 'alasan'))->toThrow(AuthorizationException::class);
    Livewire::test(ViewFollowUp::class, ['record' => $kasus->id])->assertActionHidden('kirimPesan')->assertActionHidden('tutup');
    expect(fn () => $this->followUps->forward($kasus, $this->toolman))->toThrow(WorkflowException::class);
});

it('melarang Kaprog dan siswa meneruskan', function () {
    $kasus = ($this->rusak)();

    foreach ([$this->kaprog, $this->student] as $actor) {
        expect(fn () => $this->followUps->forward($kasus, $actor))->toThrow(AuthorizationException::class);
    }
    expect($kasus->fresh()->status)->toBe(FollowUpStatus::Open);
});

it('hanya menampilkan kasus yang sudah diteruskan kepada Kaprog', function () {
    $kasus = ($this->rusak)();
    ($this->sebagai)($this->kaprog);

    Livewire::test(ListFollowUps::class)->assertCanNotSeeTableRecords([$kasus]);
    $this->get("/admin/tindak-lanjut/{$kasus->id}")->assertNotFound();
    expect($this->kaprog->can('view', $kasus))->toBeFalse();
    expect(fn () => $this->followUps->sendMessage($kasus, $this->kaprog, 'Halo'))->toThrow(WorkflowException::class);

    $this->followUps->forward($kasus, $this->toolman, 'Perlu ganti engsel');
    Livewire::test(ListFollowUps::class)
        ->assertCanSeeTableRecords([$kasus])
        ->filterTable('status', [FollowUpStatus::Resolved->value])->assertCanNotSeeTableRecords([$kasus])
        ->filterTable('status', [FollowUpStatus::Forwarded->value])->assertCanSeeTableRecords([$kasus]);
    $this->get("/admin/tindak-lanjut/{$kasus->id}")->assertOk()
        ->assertSee('Engsel patah')->assertSee('Perlu ganti engsel')->assertSee('Kurang baik')->assertSee('Rusak berat')->assertSee('Budi');
});

it('melarang siswa membuka Tindak lanjut', function () {
    $kasus = ($this->diteruskan)();
    $this->actingAs($this->student);

    $this->get('/admin/tindak-lanjut')->assertRedirect('/siswa');
    $this->get("/admin/tindak-lanjut/{$kasus->id}")->assertRedirect('/siswa');
});

it('mengizinkan Kaprog dan Admin mengirim pesan, isinya tidak masuk audit log', function (string $peran) {
    $kasus = ($this->diteruskan)();
    ($this->sebagai)($this->{$peran});

    Livewire::test(ViewFollowUp::class, ['record' => $kasus->id])
        ->callAction('kirimPesan', ['body' => ''])->assertHasFormErrors(['body' => 'required']);
    Livewire::test(ViewFollowUp::class, ['record' => $kasus->id])
        ->callAction('kirimPesan', ['body' => 'Temui saya di ruang TKJ'])->assertHasNoFormErrors()
        ->assertSee('Temui saya di ruang TKJ');

    expect($kasus->fresh()->status)->toBe(FollowUpStatus::Notified)
        ->and(FollowUpMessage::sole()->sender_id)->toBe($this->{$peran}->id)
        ->and(AuditLog::where('action', 'followup.message_sent')->count())->toBe(1)
        ->and(json_encode(AuditLog::all()))->not->toContain('Temui saya');
    expect(fn () => $this->followUps->sendMessage($kasus, $this->{$peran}, '  '))->toThrow(WorkflowException::class);
})->with(['kaprog', 'admin']);

it('menampilkan pesan hanya kepada penerimanya dan menandai dibaca', function () {
    $pesan = $this->followUps->sendMessage(($this->diteruskan)(), $this->kaprog, 'Temui saya di ruang TKJ');

    ($this->sebagai)($this->student, 'student');
    expect(Pesan::getNavigationBadge())->toBe('1');
    $this->get('/siswa/pesan')->assertOk()->assertSee('Temui saya di ruang TKJ');
    Livewire::test(Pesan::class)->assertSee('Belum dibaca')->call('tandaiDibaca', $pesan->id)->assertSee('Sudah dibaca');
    expect($pesan->fresh()->read_at)->not->toBeNull()->and(Pesan::getNavigationBadge())->toBeNull();
});

it('tidak memperlihatkan kasus atau pesan kepada siswa lain', function () {
    $kasus = ($this->diteruskan)();
    $pesan = $this->followUps->sendMessage($kasus, $this->kaprog, 'Temui saya di ruang TKJ');

    ($this->sebagai)($this->other, 'student');
    expect(Pesan::getNavigationBadge())->toBeNull();
    Livewire::test(Pesan::class)->assertDontSee('Temui saya');
    Livewire::test(Pesan::class)->call('tandaiDibaca', $pesan->id)->assertNotFound();
    Livewire::test(PinjamanSaya::class)->assertDontSee('Temui saya')->assertDontSee('kerusakan');

    foreach ([$this->other, $this->kaprog, $this->toolman] as $actor) {
        expect(fn () => $this->followUps->markRead($pesan, $actor))->toThrow(AuthorizationException::class);
    }
    expect($pesan->fresh()->read_at)->toBeNull()->and($this->other->can('view', $kasus))->toBeFalse();
});

it('menampilkan status kasus di Pinjaman saya tanpa catatan internal', function () {
    $kasus = ($this->diteruskan)();
    ($this->sebagai)($this->student, 'student');

    Livewire::test(PinjamanSaya::class)
        ->assertSee('Laporan kerusakan sudah diteruskan ke Kaprog, menunggu tanggapan')->assertDontSee('Perlu ganti engsel');

    $this->followUps->sendMessage($kasus, $this->kaprog, 'Temui saya di ruang TKJ');
    Livewire::test(PinjamanSaya::class)->assertSee('Temui saya di ruang TKJ')->assertSee('Ada 1 pesan belum dibaca');
});

it('menutup kasus saat aset diperbaiki dan menyelesaikan transaksinya', function (ConditionStatus $kondisi) {
    $kasus = ($this->diteruskan)();
    ($this->perbaiki)($kondisi);

    $kasus->refresh();
    expect($kasus->status)->toBe(FollowUpStatus::Resolved)
        ->and($kasus->resolved_at)->not->toBeNull()
        ->and($kasus->resolved_by)->toBe($this->toolman->id)
        ->and($kasus->resolved_condition)->toBe($kondisi)
        ->and($kasus->borrowingItem->item_status)->toBe(BorrowingItemStatus::Completed)
        ->and($kasus->borrowingItem->borrowing->status)->toBe(BorrowingStatus::Completed)
        ->and(Inspection::where('overall_result', InspectionResult::Damaged)->sole()->notes)->toBe('Engsel patah');
})->with([ConditionStatus::Good, ConditionStatus::Fair]);

it('menutup kasus lewat formulir Aset', function () {
    $kasus = ($this->diteruskan)();
    ($this->sebagai)($this->toolman);

    Livewire::test(ManageAssets::class)
        ->callAction(TestAction::make('edit')->table($this->unit), ['condition_status' => 'good', 'operational_status' => 'ready'])
        ->assertHasNoFormErrors();

    expect($kasus->fresh()->status)->toBe(FollowUpStatus::Resolved);
});

it('tidak menutup kasus bila aset diubah tetapi masih rusak', function () {
    $kasus = ($this->diteruskan)();
    $this->registry->update($this->unit, ['notes' => 'Menunggu suku cadang'], $this->toolman);

    expect($kasus->fresh()->status)->toBe(FollowUpStatus::Forwarded);
});

it('aman memanggil resolve dua kali', function () {
    $kasus = ($this->diteruskan)();
    ($this->perbaiki)();
    $pertama = $kasus->fresh()->resolved_at;

    $this->travel(1)->hours();
    expect($this->followUps->resolve($this->unit->fresh(), $this->admin))->toBe(0);
    ($this->perbaiki)(ConditionStatus::Fair);

    expect($kasus->fresh()->resolved_at->equalTo($pertama))->toBeTrue()
        ->and($kasus->fresh()->resolved_by)->toBe($this->toolman->id)
        ->and(AuditLog::where('action', 'followup.resolved')->count())->toBe(1);
});

it('menunggu semua item selesai sebelum transaksi dianggap selesai', function () {
    $router = Asset::factory()->create();
    $borrowing = $this->flow->request($this->student, 'Praktik', now()->addHour(), [$this->laptop->id => 1, $router->catalog_item_id => 1]);
    [$a, $b] = $borrowing->items()->get()->all();
    $this->flow->approve($borrowing, $this->toolman, [$a->id => $this->unit->id, $b->id => $router->id], now()->addHour());
    $this->flow->checkout($borrowing, $this->toolman);
    $this->flow->receive($borrowing, $this->toolman, [$a->id]);
    $this->flow->inspect($a, $this->toolman, InspectionResult::Damaged, ConditionStatus::Damaged, 'Engsel patah');

    ($this->perbaiki)();
    expect($a->fresh()->item_status)->toBe(BorrowingItemStatus::Completed)
        ->and($borrowing->fresh()->status)->toBe(BorrowingStatus::Active);
});

it('tetap menampilkan riwayat setelah diperbaiki', function () {
    $kasus = ($this->diteruskan)();
    ($this->perbaiki)();
    $riwayat = 'Rusak saat dikembalikan (catatan: Engsel patah). Diperbaiki pada';

    ($this->sebagai)($this->toolman);
    Livewire::test(ViewBorrowing::class, ['record' => $kasus->borrowingItem->borrowing_id])
        ->assertSee($riwayat)->assertSee('oleh Pak Toolman, kondisi sekarang Baik');
    Livewire::test(ViewUser::class, ['record' => $this->student->id])->assertSee($riwayat);
    Livewire::test(ManageAssets::class)
        ->mountAction(TestAction::make('detail')->table($this->unit))
        ->assertMountedActionModalSee([$riwayat, 'kondisi sekarang Baik']);

    ($this->sebagai)($this->kaprog);
    Livewire::test(ManageAssets::class)
        ->mountAction(TestAction::make('detail')->table($this->unit))
        ->assertMountedActionModalSee($riwayat);
});

it('menolak tutup tanpa alasan, dan menutup dengan alasan', function () {
    $kasus = ($this->diteruskan)();

    foreach ([null, '', '   '] as $kosong) {
        expect(fn () => $this->followUps->writeOff($kasus, $this->kaprog, $kosong))->toThrow(WorkflowException::class, 'Alasan penutupan');
    }
    expect($kasus->fresh()->status)->toBe(FollowUpStatus::Forwarded);

    ($this->sebagai)($this->kaprog);
    Livewire::test(ViewFollowUp::class, ['record' => $kasus->id])
        ->callAction('tutup', ['reason' => ''])->assertHasFormErrors(['reason' => 'required']);
    Livewire::test(ViewFollowUp::class, ['record' => $kasus->id])
        ->callAction('tutup', ['reason' => 'Tidak ekonomis diperbaiki'])->assertHasNoFormErrors();

    expect($kasus->fresh())->status->toBe(FollowUpStatus::WrittenOff)->closing_reason->toBe('Tidak ekonomis diperbaiki');
    expect($this->unit->fresh())->operational_status->toBe(OperationalStatus::Unusable)->condition_status->toBe(ConditionStatus::Damaged);
    expect($kasus->borrowingItem->borrowing->fresh()->status)->toBe(BorrowingStatus::Completed);
    expect(fn () => $this->followUps->sendMessage($kasus, $this->kaprog, 'Halo'))->toThrow(WorkflowException::class);
});

it('menghitung kasus terbuka di Ringkasan Kaprog', function () {
    ($this->sebagai)($this->kaprog);
    $angka = fn (): int => (int) collect((fn () => $this->getStats())->call(Livewire::test(RingkasanAset::class)->instance()))
        ->first(fn ($stat) => $stat->getLabel() === 'Perlu tindak lanjut')->getValue();

    ($this->rusak)($this->other, Asset::factory()->create());
    expect($angka())->toBe(0);

    $kasus = ($this->diteruskan)();
    expect($angka())->toBe(1);

    $this->followUps->sendMessage($kasus, $this->kaprog, 'Halo');
    expect($angka())->toBe(1);

    ($this->perbaiki)();
    expect($angka())->toBe(0);
});

it('membuatkan kasus untuk item rusak lama saat migrasi', function () {
    $kasus = ($this->rusak)();
    $migrasi = require database_path('migrations/2026_12_01_000006_create_follow_ups_tables.php');
    // Urutan turun yang sebenarnya: tabel yang merujuk kasus lebih dulu.
    (require database_path('migrations/2026_12_26_000003_create_follow_up_photos_table.php'))->down();
    $migrasi->down();
    $migrasi->up();

    $baru = DB::table('follow_ups')->sole();
    expect($baru->borrowing_item_id)->toBe($kasus->borrowing_item_id)
        ->and($baru->status)->toBe('open')->and($baru->damage_notes)->toBe('Engsel patah')
        ->and($baru->checkout_condition)->toBe('fair')->and($baru->return_condition)->toBe('damaged')
        ->and($baru->student_id)->toBe($this->student->id);
});

it('membuka Tindak lanjut untuk semua peran petugas', function (string $peran) {
    $this->actingAs($this->{$peran})->get('/admin/tindak-lanjut')->assertOk();
})->with(['toolman', 'admin', 'kaprog']);

it('menampilkan antrean rusak di Meja Toolman', function () {
    $this->actingAs($this->toolman)->get('/admin/meja')->assertOk()->assertSee('Rusak, belum diteruskan');
});

it('menghapus kasus dan pesan saat data demo dikembalikan', function () {
    $this->seed();
    $unit = Asset::firstWhere('inventory_number', 'DEMO-015');
    $kasus = ($this->diteruskan)($this->student, $unit);
    $this->followUps->sendMessage($kasus, $this->kaprog, 'Halo');

    $this->artisan('pikat:demo-reset --force')->assertSuccessful();
    expect(FollowUp::where('student_id', $this->student->id)->count())->toBe(0)->and(FollowUpMessage::count())->toBe(0)
        ->and(Borrowing::where('user_id', $this->student->id)->count())->toBe(0);
});
