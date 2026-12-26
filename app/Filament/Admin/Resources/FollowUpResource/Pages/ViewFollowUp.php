<?php

namespace App\Filament\Admin\Resources\FollowUpResource\Pages;

use App\Filament\Admin\Actions\FollowUpActions;
use App\Filament\Admin\Resources\FollowUpResource;
use App\Models\FollowUp;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Facades\Gate;

class ViewFollowUp extends Page
{
    use InteractsWithRecord;

    protected static string $resource = FollowUpResource::class;

    protected static ?string $title = 'Tindak lanjut kerusakan';

    protected string $view = 'filament.admin.tindak-lanjut';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        Gate::authorize('view', $this->getRecord());
    }

    protected function getHeaderActions(): array
    {
        return [FollowUpActions::message(), FollowUpActions::writeOff()];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        Gate::authorize('view', $this->getRecord());

        return [
            'internal' => Gate::allows('viewInternal', $this->getRecord()),
            'kasus' => FollowUp::query()
                ->with([
                    'student', 'forwarder', 'resolver', 'messages.sender', 'photos', 'asset.photo', 'asset.catalogItem.coverPhoto',
                    'borrowingItem.borrowing', 'borrowingItem.components',
                ])
                ->findOrFail($this->getRecord()->getKey()),
        ];
    }
}
