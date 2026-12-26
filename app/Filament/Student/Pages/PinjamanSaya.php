<?php

namespace App\Filament\Student\Pages;

use App\Filament\Support\IsianTenggat;
use App\Filament\Support\Jalankan;
use App\Filament\Support\TurDemo;
use App\Models\Borrowing;
use App\Models\FollowUpMessage;
use App\Services\DueExtensionService;
use App\Services\SanctionService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Livewire\WithPagination;

class PinjamanSaya extends Page
{
    use WithPagination;

    protected static ?string $title = 'Pinjaman saya';

    protected static ?string $slug = 'pinjaman';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.student.pinjaman-saya';

    /** Penanda tur demo (App\Filament\Support\TurDemo). Kosong di luar demo. */
    public static function getNavigationItems(): array
    {
        return TurDemo::tandaiNavigasi(parent::getNavigationItems(), 'nav-pinjaman');
    }

    public function tambahWaktuAction(): Action
    {
        return Action::make('tambahWaktu')
            ->label('Ajukan tambah waktu')
            ->icon(Heroicon::OutlinedClock)
            ->outlined()
            ->modalHeading('Ajukan tambah waktu')
            ->modalWidth(Width::Large)
            ->fillForm(fn (array $arguments): array => ['requested_due_at' => $this->pinjamanSendiri($arguments)->approved_due_at])
            ->schema(fn (array $arguments): array => [
                IsianTenggat::buat(
                    'requested_due_at',
                    __('peminjaman.waktu_kembali_baru'),
                    __('peminjaman.bantuan_tambah_waktu_siswa'),
                    $this->pinjamanSendiri($arguments)->approved_due_at,
                ),
                Textarea::make('reason')->label('Alasan')->markAsRequired()->rule('required')->maxLength(1000)->rows(3)
                    ->validationMessages(['required' => 'Alasan tambah waktu wajib diisi.']),
            ])
            ->modalSubmitActionLabel('Ajukan')
            ->action(fn (Action $action, array $arguments, array $data, DueExtensionService $extensions) => Jalankan::aksi(
                $action,
                fn () => $extensions->request(
                    $this->pinjamanSendiri($arguments),
                    auth()->user(),
                    Carbon::parse($data['requested_due_at'], 'UTC'),
                    $data['reason'],
                ),
                'Permintaan terkirim',
                'Tunggu keputusan Toolman.',
            ));
    }

    /**
     * Dibatasi ke pemilik akun, jadi nomor yang dimanipulasi tidak menjangkau transaksi orang lain.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function pinjamanSendiri(array $arguments): Borrowing
    {
        return Borrowing::query()->whereBelongsTo(auth()->user())->findOrFail((int) ($arguments['pinjaman'] ?? 0));
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return [
            'pesanBaru' => FollowUpMessage::query()->forStudent(auth()->user())->unread()->count(),
            'tambahWaktu' => app(DueExtensionService::class),
            'sanksi' => app(SanctionService::class)->state(auth()->user()),
            // Selalu dibatasi ke pemilik akun (FR-01.6).
            'pinjaman' => Borrowing::query()
                ->whereBelongsTo(auth()->user())
                ->with(['items.catalogItem', 'items.asset.photo', 'items.asset.catalogItem.coverPhoto', 'items.followUp.messages', 'items.components', 'extensions'])
                ->latest('id')
                ->paginate(10),
        ];
    }
}
