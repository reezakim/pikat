<?php

namespace App\Filament\Admin\Resources\UserResource\Pages;

use App\Enums\RoleName;
use App\Filament\Admin\Actions\ArchiveActions;
use App\Filament\Admin\Resources\UserResource;
use App\Filament\Support\FotoProfil;
use App\Filament\Support\Jalankan;
use App\Models\User;
use App\Services\AccountManager;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Database\Eloquent\Builder;

class ManageUsers extends ManageRecords
{
    public const TAB_ARSIP = 'arsip';

    protected static string $resource = UserResource::class;

    /**
     * Hanya Admin. Petugas lain hanya melihat siswa dan Guru, jadi sebagian besar tabnya selalu kosong.
     *
     * @return array<string, Tab>
     */
    #[Unexposed]
    public function getTabs(): array
    {
        if (! auth()->user()?->can('viewArchive', User::class)) {
            return [];
        }

        // Dihitung saat tampil, setelah aksi selesai, dengan satu kueri untuk semua tab.
        $jumlah = null;
        $hitung = function () use (&$jumlah): array {
            return $jumlah ??= User::query()->toBase()->join('roles', 'roles.id', '=', 'users.role_id')
                ->groupByRaw('1')->selectRaw("CASE WHEN users.archived_at IS NULL THEN roles.name ELSE '".self::TAB_ARSIP."' END AS kelompok, count(*) AS jumlah")
                ->pluck('jumlah', 'kelompok')->all();
        };

        $tabs = ['semua' => Tab::make('Semua')
            ->badge(fn (): string => (string) array_sum(array_diff_key($hitung(), [self::TAB_ARSIP => true])))
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->active())
            ->excludeQueryWhenResolvingRecord()];

        foreach (RoleName::displayOrder() as $role) {
            $tabs[$role->value] = Tab::make($role->getLabel())
                ->badge(fn (): string => (string) ($hitung()[$role->value] ?? 0))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->active()->whereRelation('role', 'name', $role->value))
                // Akun yang perannya diubah tetap bisa diproses sampai aksinya selesai. Tab bukan batas izin.
                ->excludeQueryWhenResolvingRecord();
        }

        $tabs[self::TAB_ARSIP] = Tab::make('Arsip')
            ->badge(fn (): string => (string) ($hitung()[self::TAB_ARSIP] ?? 0))
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->archived())
            ->excludeQueryWhenResolvingRecord();

        return $tabs;
    }

    protected function getHeaderActions(): array
    {
        return [
            ArchiveActions::arsipkanKelas(),
            CreateAction::make()->label('Buat akun')->createAnother(false)
                ->using(function (CreateAction $action, array $data, AccountManager $accounts): User {
                    $user = Jalankan::coba($action, fn () => $accounts->create($data, auth()->user()));
                    FotoProfil::buangSementara($data['avatar'] ?? null);

                    return $user;
                }),
        ];
    }
}
