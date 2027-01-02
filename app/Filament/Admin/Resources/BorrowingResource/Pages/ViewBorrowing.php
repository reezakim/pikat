<?php

namespace App\Filament\Admin\Resources\BorrowingResource\Pages;

use App\Filament\Admin\Actions\BorrowingActions;
use App\Filament\Admin\Resources\BorrowingResource;
use Filament\Resources\Pages\ViewRecord;
use Livewire\Attributes\On;

class ViewBorrowing extends ViewRecord
{
    protected static string $resource = BorrowingResource::class;

    #[On(BorrowingActions::REFRESH_EVENT)]
    public function muatUlang(): void
    {
        $this->record->refresh();
    }

    protected function getHeaderActions(): array
    {
        return [
            BorrowingActions::receipt(),
            BorrowingActions::review(),
            BorrowingActions::checkout(),
            BorrowingActions::receive(),
        ];
    }
}
