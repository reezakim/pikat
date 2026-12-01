<?php

namespace App\Filament\Admin\Actions;

use App\Filament\Support\Jalankan;
use App\Models\Manufacturer;
use App\Services\ManufacturerMerge;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Menggabungkan pabrikan ganda. Aturannya ditegakkan ManufacturerMerge. */
class ManufacturerActions
{
    public static function gabungkan(): Action
    {
        return Action::make('gabungkan')
            ->label('Gabungkan ke...')
            ->icon(Heroicon::OutlinedArrowsPointingIn)
            ->color('gray')
            ->visible(fn (): bool => Gate::allows('bulkDelete', Manufacturer::class))
            ->modalHeading(fn (Manufacturer $record): string => "Gabungkan {$record->name}")
            ->modalDescription('Semua barang pabrikan ini dipindah ke pabrikan tujuan, lalu pabrikan ini dihapus permanen.')
            ->schema(fn (Manufacturer $record): array => [
                Select::make('tujuan')->label('Pabrikan tujuan')->required()->searchable()->live()
                    ->options(fn (): array => Manufacturer::query()->whereKeyNot($record->id)->orderBy('name')->orderBy('id')->pluck('name', 'id')->all())
                    ->default(fn (): ?int => Manufacturer::sameName($record->name, $record->id)?->id)
                    ->validationMessages(['required' => 'Pilih pabrikan tujuan.']),
                TextEntry::make('pratinjau')->label('Pratinjau')->listWithLineBreaks()
                    ->state(fn (Get $get): array => self::pratinjau($record, (int) $get('tujuan'))),
                TextInput::make('konfirmasi')->label("Ketik ulang \"{$record->name}\"")
                    ->required()->rule(Rule::in([$record->name]))
                    ->validationMessages(['in' => 'Nama tidak sama. Tidak ada yang digabung.'])
                    ->autocomplete(false),
            ])
            ->modalSubmitActionLabel('Gabungkan')
            ->action(fn (Action $action, Manufacturer $record, array $data, ManufacturerMerge $merge) => Jalankan::aksi(
                $action,
                fn () => $merge->run($record, Manufacturer::query()->findOrFail((int) $data['tujuan']), auth()->user()),
                'Pabrikan digabung',
            ));
    }

    /** @return list<string> */
    private static function pratinjau(Manufacturer $record, int $tujuan): array
    {
        $target = Manufacturer::query()->find($tujuan);

        if ($target === null) {
            return ['Pilih pabrikan tujuan.'];
        }

        $rencana = app(ManufacturerMerge::class)->preview($record, $target, auth()->user());

        return [
            count($rencana['moved'])." barang dipindah ke {$target->name}.",
            ...array_values($rencana['moved']),
            ...array_map(fn (string $nama): string => "Bentrok, sudah ada di {$target->name}: {$nama}", array_values($rencana['conflicts'])),
        ];
    }
}
