<?php

namespace App\Filament\Admin\Resources\UserResource\Pages;

use App\Enums\RoleName;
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
    protected static string $resource = UserResource::class;

    /**
     * Hanya Admin. Petugas lain hanya melihat siswa, jadi tab peran lain selalu kosong.
     *
     * @return array<string, Tab>
     */
    #[Unexposed]
    public function getTabs(): array
    {
        if (! auth()->user()?->hasRole(RoleName::Admin)) {
            return [];
        }

        // Dihitung saat tampil, setelah aksi selesai, dengan satu kueri untuk semua tab.
        $jumlah = null;
        $hitung = function () use (&$jumlah): array {
            return $jumlah ??= User::query()->toBase()->join('roles', 'roles.id', '=', 'users.role_id')
                ->groupBy('roles.name')->selectRaw('roles.name, count(*) AS jumlah')->pluck('jumlah', 'name')->all();
        };

        $tabs = ['semua' => Tab::make('Semua')->badge(fn (): string => (string) array_sum($hitung()))];

        foreach (RoleName::displayOrder() as $role) {
            $tabs[$role->value] = Tab::make($role->getLabel())
                ->badge(fn (): string => (string) ($hitung()[$role->value] ?? 0))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereRelation('role', 'name', $role->value))
                // Akun yang perannya diubah tetap bisa diproses sampai aksinya selesai. Tab bukan batas izin.
                ->excludeQueryWhenResolvingRecord();
        }

        return $tabs;
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Buat akun')->createAnother(false)
                ->using(function (CreateAction $action, array $data, AccountManager $accounts): User {
                    $user = Jalankan::coba($action, fn () => $accounts->create($data, auth()->user()));
                    FotoProfil::buangSementara($data['avatar'] ?? null);

                    return $user;
                }),
        ];
    }
}
