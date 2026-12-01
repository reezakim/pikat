<?php

namespace App\Filament\Admin\Actions;

use App\Enums\BulkTarget;
use App\Filament\Admin\Resources\AssetResource\Pages\ManageAssets;
use App\Filament\Support\Jalankan;
use App\Services\BulkDeletion;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Component;

/** Aksi massal Hapus untuk Admin. Aturannya ditegakkan BulkDeletion. */
class HapusMassal
{
    public static function buat(BulkTarget $target): BulkAction
    {
        // Filament menyusun isi jendela sebelum memeriksa aksi tersembunyi, jadi yang tidak berhak mendapat pratinjau kosong.
        // Yang menolak tetap BulkDeletion.
        $pratinjau = fn (Collection $records): array => Gate::allows('bulkDelete', $target->model())
            ? app(BulkDeletion::class)->preview($target, self::id($records), auth()->user())
            : ['deletable' => [], 'held' => []];

        return BulkAction::make('hapusMassal')
            ->label('Hapus')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn (): bool => Gate::allows('bulkDelete', $target->model()))
            ->modalHeading("Hapus {$target->label()} terpilih")
            ->modalWidth(Width::ThreeExtraLarge)
            ->modalContent(fn (Collection $records) => view('filament.admin.hapus-massal', [
                ...$pratinjau($records),
                'stok' => $target === BulkTarget::Stock,
            ]))
            ->schema(function (Collection $records) use ($pratinjau): array {
                $jumlah = count($pratinjau($records)['deletable']);

                return $jumlah === 0 ? [] : [
                    TextInput::make('jumlah')->label("Ketik {$jumlah} untuk menghapus {$jumlah} data")
                        ->required()->rule(Rule::in([(string) $jumlah]))
                        ->validationMessages(['required' => 'Ketik jumlahnya.', 'in' => "Ketik {$jumlah}. Tidak ada yang dihapus."])
                        ->autocomplete(false)->extraInputAttributes(['inputmode' => 'numeric']),
                ];
            })
            ->modalSubmitActionLabel('Hapus permanen')
            ->modalSubmitAction(fn (Action $action, Collection $records): Action => $action->disabled(fn (): bool => $pratinjau($records)['deletable'] === []))
            ->deselectRecordsAfterCompletion()
            ->action(function (BulkAction $action, Collection $records, array $data, BulkDeletion $service, Component $livewire) use ($target): void {
                $hasil = Jalankan::coba($action, fn () => $service->run($target, self::id($records), (int) ($data['jumlah'] ?? 0), auth()->user()));

                self::laporkan($hasil);

                if ($livewire instanceof ManageAssets) {
                    $livewire->hitungUlangTab();
                }
            });
    }

    /** @param  array{deleted: int, held: array<int, array{name: string, reason: string}>, files_failed: int}  $hasil */
    private static function laporkan(array $hasil): void
    {
        $ditahan = collect($hasil['held'])->countBy('reason')->map(fn (int $jumlah, string $alasan): string => "{$jumlah} {$alasan}")->implode('; ');
        $isi = array_filter([
            $ditahan === '' ? null : 'Ditahan '.count($hasil['held']).": {$ditahan}.",
            $hasil['files_failed'] === 0 ? null : "{$hasil['files_failed']} berkas foto gagal dihapus dari disk dan dicatat di log.",
        ]);

        Notification::make()->title("{$hasil['deleted']} data dihapus")->body(implode(' ', $isi))
            ->status($hasil['files_failed'] === 0 ? 'success' : 'warning')->persistent()->send();
    }

    /** @return array<int, int> */
    private static function id(Collection $records): array
    {
        return $records->map(fn ($record): int => (int) $record->getKey())->values()->all();
    }
}
