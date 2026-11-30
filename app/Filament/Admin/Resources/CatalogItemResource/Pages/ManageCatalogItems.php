<?php

namespace App\Filament\Admin\Resources\CatalogItemResource\Pages;

use App\Filament\Admin\Resources\CatalogItemResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCatalogItems extends ManageRecords
{
    protected static string $resource = CatalogItemResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Tambah barang')->createAnother(false)];
    }
}
