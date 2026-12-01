<?php

namespace App\Filament\Admin\Resources\CatalogItemResource\Pages;

use App\Filament\Admin\Resources\CatalogItemResource;
use App\Filament\Support\Jalankan;
use App\Models\CatalogItem;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageCatalogItems extends ManageRecords
{
    protected static string $resource = CatalogItemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Tambah barang')->createAnother(false)
                ->using(fn (CreateAction $action, array $data): CatalogItem => Jalankan::coba($action, fn () => CatalogItem::create($data))),
        ];
    }
}
