<?php

namespace App\Filament\Admin\Resources\UserResource\Pages;

use App\Filament\Admin\Actions\AccountActions;
use App\Filament\Admin\Actions\ArchiveActions;
use App\Filament\Admin\Actions\SanctionActions;
use App\Filament\Admin\Resources\UserResource;
use App\Services\StudentHistory;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Facades\Gate;
use Livewire\WithPagination;

/** Profil siswa atau Guru untuk petugas. Aksinya mencabut sanksi (Toolman dan Admin), serta mengarsipkan, memulihkan, dan menghapus akun (Admin). */
class ViewUser extends Page
{
    use InteractsWithRecord;
    use WithPagination;

    protected static string $resource = UserResource::class;

    protected static ?string $title = 'Profil peminjam';

    protected string $view = 'filament.admin.profil-siswa';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        $this->pastikanBoleh();
    }

    protected function getHeaderActions(): array
    {
        return [SanctionActions::cabut(), ArchiveActions::arsipkan(), ArchiveActions::pulihkan(), AccountActions::hapus()];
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
        abort_unless($this->getRecord()->isStudent() || $this->getRecord()->isTeacher(), 404);
    }
}
