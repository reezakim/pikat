<?php

namespace App\Filament\Admin\Resources\UserResource\Pages;

use App\Filament\Admin\Actions\AccountActions;
use App\Filament\Admin\Actions\SanctionActions;
use App\Filament\Admin\Resources\UserResource;
use App\Services\StudentHistory;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Facades\Gate;
use Livewire\WithPagination;

/** Profil siswa untuk petugas. Aksinya mencabut sanksi (Toolman dan Admin) dan menghapus akun tanpa riwayat (Admin). */
class ViewUser extends Page
{
    use InteractsWithRecord;
    use WithPagination;

    protected static string $resource = UserResource::class;

    protected static ?string $title = 'Profil siswa';

    protected string $view = 'filament.admin.profil-siswa';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        $this->pastikanBoleh();
    }

    protected function getHeaderActions(): array
    {
        return [SanctionActions::cabut(), AccountActions::hapus()];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        // Diperiksa lagi pada setiap permintaan Livewire, bukan hanya saat halaman dibuka.
        $this->pastikanBoleh();

        $siswa = $this->getRecord();
        $riwayat = app(StudentHistory::class);

        return [
            'siswa' => $siswa,
            'jumlahPinjam' => $riwayat->borrowedCount($siswa),
            'riwayat' => $riwayat->items($siswa),
            'terlambat' => $riwayat->late($siswa)->get(),
            'sanksi' => $siswa->sanctions()->latest('id')
                ->with(['releaser', 'borrowing.items.catalogItem', 'borrowing.items.returnInspection'])->get(),
            'rusak' => $riwayat->damaged($siswa)->get(),
        ];
    }

    private function pastikanBoleh(): void
    {
        Gate::authorize('view', $this->getRecord());
        abort_unless($this->getRecord()->isStudent(), 404);
    }
}
