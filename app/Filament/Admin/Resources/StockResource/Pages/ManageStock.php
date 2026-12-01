<?php

namespace App\Filament\Admin\Resources\StockResource\Pages;

use App\Filament\Admin\Actions\StockActions;
use App\Filament\Admin\Resources\StockResource;
use Filament\Resources\Pages\ManageRecords;

class ManageStock extends ManageRecords
{
    protected static string $resource = StockResource::class;

    protected function getHeaderActions(): array
    {
        return [StockActions::tambahJenis()];
    }
}
