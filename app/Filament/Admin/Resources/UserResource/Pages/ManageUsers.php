<?php

namespace App\Filament\Admin\Resources\UserResource\Pages;

use App\Filament\Admin\Resources\UserResource;
use App\Filament\Support\FotoProfil;
use App\Filament\Support\Jalankan;
use App\Models\User;
use App\Services\AccountManager;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageUsers extends ManageRecords
{
    protected static string $resource = UserResource::class;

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
