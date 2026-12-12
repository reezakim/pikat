<?php

namespace App\Filament\Student\Pages;

use App\Filament\Support\TurDemo;
use App\Models\FollowUpMessage;
use App\Services\FollowUps;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\WithPagination;

/** Pesan Kaprog tentang kerusakan. Satu arah, hanya milik siswa yang masuk. */
class Pesan extends Page
{
    use WithPagination;

    protected static ?string $title = 'Pesan';

    protected static ?string $slug = 'pesan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.student.pesan';

    /** Penanda tur demo (App\Filament\Support\TurDemo). Kosong di luar demo. */
    public static function getNavigationItems(): array
    {
        return TurDemo::tandaiNavigasi(parent::getNavigationItems(), 'nav-pesan');
    }

    public static function getNavigationBadge(): ?string
    {
        $student = auth()->user();
        $jumlah = $student === null ? 0 : FollowUpMessage::query()->forStudent($student)->unread()->count();

        return $jumlah > 0 ? (string) $jumlah : null;
    }

    public function tandaiDibaca(int $id): void
    {
        // Dibatasi ke pesan sendiri, jadi id yang dimanipulasi menghasilkan 404.
        $pesan = FollowUpMessage::query()->forStudent(auth()->user())->findOrFail($id);

        app(FollowUps::class)->markRead($pesan, auth()->user());
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return [
            'pesan' => FollowUpMessage::query()->forStudent(auth()->user())
                ->with(['sender', 'followUp.asset.catalogItem', 'followUp.borrowingItem'])
                ->latest('id')->paginate(10),
        ];
    }
}
