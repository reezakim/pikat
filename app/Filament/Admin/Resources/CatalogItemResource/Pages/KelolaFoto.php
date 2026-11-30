<?php

namespace App\Filament\Admin\Resources\CatalogItemResource\Pages;

use App\Filament\Admin\Resources\CatalogItemResource;
use App\Filament\Support\FotoBarang;
use App\Filament\Support\Jalankan;
use App\Models\Photo;
use App\Services\PhotoManager;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Gate;

/** Foto templat satu model. Izin ditegakkan lagi oleh PhotoManager. */
class KelolaFoto extends Page
{
    use InteractsWithRecord;

    protected static string $resource = CatalogItemResource::class;

    protected static ?string $title = 'Foto model';

    protected string $view = 'filament.admin.foto-model';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        Gate::authorize('update', $this->getRecord());
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->getRecord()->name;
    }

    public function unggahAction(): Action
    {
        return Action::make('unggah')
            ->label('Unggah foto')
            ->icon(Heroicon::ArrowUpTray)
            ->modalHeading('Unggah foto model')
            ->modalWidth(Width::Large)
            ->schema([
                FotoBarang::isian('files', 'Foto')->multiple()->maxFiles(5)->required()
                    ->helperText('Paling banyak 5 foto sekaligus. JPG, PNG, atau WebP, maksimal 5 MB per foto.'),
                TextInput::make('caption')->label('Keterangan (opsional)')->maxLength(255),
            ])
            ->modalSubmitActionLabel('Unggah')
            ->action(function (Action $action, array $data, PhotoManager $photos): void {
                Jalankan::aksi(
                    $action,
                    fn () => $photos->addToModel($this->getRecord(), array_values($data['files']), auth()->user(), $data['caption'] ?? null),
                    'Foto tersimpan',
                );
                FotoBarang::buangSementara($data['files']);
            });
    }

    public function jadikanSampulAction(): Action
    {
        return Action::make('jadikanSampul')
            ->label('Jadikan sampul')
            ->outlined()
            ->action(fn (Action $action, array $arguments, PhotoManager $photos) => Jalankan::aksi(
                $action,
                fn () => $photos->setCover($this->getRecord(), $this->foto($arguments), auth()->user()),
                'Sampul diganti',
            ));
    }

    public function hapusAction(): Action
    {
        return Action::make('hapus')
            ->label('Hapus')
            ->color('danger')
            ->outlined()
            ->requiresConfirmation()
            ->modalHeading('Hapus foto')
            ->modalDescription('Foto dihapus permanen. Bila foto ini sampul, barang tampil dengan ikon bawaan sampai sampul baru dipilih.')
            ->modalSubmitActionLabel('Hapus foto')
            ->action(fn (Action $action, array $arguments, PhotoManager $photos) => Jalankan::aksi(
                $action,
                fn () => $photos->delete($this->foto($arguments), auth()->user()),
                'Foto dihapus',
            ));
    }

    protected function getHeaderActions(): array
    {
        return [$this->unggahAction()];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        Gate::authorize('update', $this->getRecord());

        return [
            'sampul' => $this->getRecord()->newQuery()->whereKey($this->getRecord()->getKey())->value('photo_id'),
            'foto' => $this->getRecord()->photos()->withCount('assets')->orderBy('id')->get(),
        ];
    }

    /** @param  array<string, mixed>  $arguments */
    private function foto(array $arguments): Photo
    {
        // Dibatasi ke model ini, jadi id yang dimanipulasi tidak menjangkau model lain.
        return $this->getRecord()->photos()->findOrFail((int) ($arguments['foto'] ?? 0));
    }
}
