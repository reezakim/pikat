<?php

namespace App\Filament\Admin\Resources\AssetTypeResource\Pages;

use App\Filament\Admin\Resources\AssetTypeResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageAssetTypes extends ManageRecords
{
    protected static string $resource = AssetTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Tambah tipe')->createAnother(false)];
    }
}
