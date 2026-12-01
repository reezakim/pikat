<?php

namespace App\Filament\Admin\Actions;

use App\Enums\RoleName;
use App\Exceptions\WorkflowException;
use App\Filament\Admin\Resources\UserResource\Pages\ManageUsers;
use App\Filament\Support\Jalankan;
use App\Models\User;
use App\Services\AccountArchive;
use App\Support\Kelas;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Gate;

/** Arsip dan pulih akun. Aturannya ditegakkan AccountArchive. */
class ArchiveActions
{
    public static function arsipkan(): Action
    {
        return Action::make('arsipkan')
            ->label('Arsipkan')
            ->icon(Heroicon::OutlinedArchiveBox)
            ->color('gray')
            ->visible(fn (?User $record): bool => $record !== null && Gate::allows('archive', $record))
            ->modalHeading(fn (User $record): string => "Arsipkan {$record->name}")
            ->modalDescription(function (User $record, AccountArchive $archive): string {
                $belum = $archive->obligations($record);

                return 'Akun tidak bisa masuk dan hilang dari daftar. Riwayatnya tetap, dan akun bisa dipulihkan.'
                    .($belum === [] ? '' : ' Perhatian, masih ada: '.implode(', ', $belum).'.');
            })
            ->schema([self::alasan()])
            ->modalSubmitActionLabel('Arsipkan')
            ->action(fn (Action $action, User $record, array $data, AccountArchive $archive) => Jalankan::aksi(
                $action,
                fn () => $archive->archive($record, auth()->user(), $data['alasan'] ?? null),
                'Akun diarsipkan',
                "{$record->name} tidak bisa masuk lagi sampai dipulihkan.",
            ));
    }

    public static function pulihkan(): Action
    {
        return Action::make('pulihkan')
            ->label('Pulihkan')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->visible(fn (?User $record): bool => $record !== null && Gate::allows('restore', $record))
            ->modalHeading(fn (User $record): string => "Pulihkan {$record->name}")
            ->modalDescription('Akun bisa masuk lagi dengan kata sandi lamanya, dan wajib menggantinya saat itu juga.')
            ->schema([self::alasan()])
            ->modalSubmitActionLabel('Pulihkan')
            ->action(fn (Action $action, User $record, array $data, AccountArchive $archive) => Jalankan::aksi(
                $action,
                fn () => $archive->restore($record, auth()->user(), $data['alasan'] ?? null),
                'Akun dipulihkan',
            ));
    }

    public static function arsipkanKelas(): Action
    {
        return Action::make('arsipkanKelas')
            ->label('Arsipkan kelas')
            ->icon(Heroicon::OutlinedArchiveBox)
            ->color('gray')
            ->visible(fn (): bool => Gate::allows('archiveClass', User::class))
            ->modalHeading('Arsipkan siswa satu kelas')
            // Filter kelas yang sedang dipakai langsung terisi bila hanya satu pilihan.
            ->fillForm(fn (ManageUsers $livewire): array => self::dariFilter($livewire->tableFilters ?? []))
            ->schema([
                Select::make('tingkat')->label('Tingkat')->required()->live()
                    ->options(array_combine(Kelas::TINGKAT, array_map(strval(...), Kelas::TINGKAT))),
                Select::make('jurusan')->label('Jurusan')->placeholder('Semua jurusan')->live()
                    ->options(fn (): array => self::kelas()->whereNotNull('jurusan')->distinct()->orderBy('jurusan')->pluck('jurusan', 'jurusan')->all())
                    ->afterStateUpdated(fn (Set $set) => $set('rombel', null)),
                Select::make('rombel')->label('Rombel')->placeholder('Semua rombel')->live()
                    ->visible(fn (Get $get): bool => filled($get('jurusan')))
                    ->options(fn (Get $get): array => self::kelas()->where('jurusan', (string) $get('jurusan'))->whereNotNull('rombel')
                        ->groupBy('rombel')->orderByRaw('length(rombel)')->orderBy('rombel')->pluck('rombel', 'rombel')->all()),
                TextEntry::make('pratinjau')->label('Pratinjau')->listWithLineBreaks()
                    ->state(fn (Get $get): array => self::pratinjau($get)),
                self::alasan(),
                TextInput::make('konfirmasi')->label('Ketik nama kelas di pratinjau')->required()->autocomplete(false),
            ])
            ->modalSubmitActionLabel('Arsipkan kelas')
            ->action(function (Action $action, array $data, AccountArchive $archive): void {
                $hasil = Jalankan::coba($action, fn () => $archive->archiveClass($data, $data['konfirmasi'], auth()->user(), $data['alasan'] ?? null));
                $dilewati = collect($hasil['skipped'])->map(fn (array $baris): string => "{$baris['name']} ({$baris['reason']})")->implode('; ');

                Notification::make()->title("{$hasil['archived']} siswa kelas {$hasil['label']} diarsipkan")
                    ->body($dilewati === '' ? null : 'Dilewati '.count($hasil['skipped']).": {$dilewati}.")
                    ->success()->persistent()->send();
            });
    }

    private static function alasan(): Textarea
    {
        return Textarea::make('alasan')->label('Alasan')->rows(2)->maxLength(1000)->placeholder('Boleh kosong');
    }

    /** @return list<string> */
    private static function pratinjau(Get $get): array
    {
        // Filament bisa menyusun isi jendela sebelum memeriksa aksi tersembunyi. Yang menolak tetap AccountArchive.
        if (! Gate::allows('archiveClass', User::class)) {
            return [];
        }

        try {
            $rencana = app(AccountArchive::class)->previewClass(
                ['tingkat' => $get('tingkat'), 'jurusan' => $get('jurusan'), 'rombel' => $get('rombel')],
                auth()->user(),
            );
        } catch (WorkflowException $exception) {
            return [$exception->getMessage()];
        }

        return [
            "Nama kelas: {$rencana['label']}",
            count($rencana['archive']).' siswa akan diarsipkan, '.count($rencana['skipped']).' dilewati.',
            ...array_map(fn (array $baris): string => "Dilewati: {$baris['name']} ({$baris['reason']})", array_values($rencana['skipped'])),
        ];
    }

    /**
     * @param  array<string, mixed>  $filter
     * @return array<string, mixed>
     */
    private static function dariFilter(array $filter): array
    {
        $satu = function (string $nama) use ($filter): ?string {
            $nilai = $filter[$nama]['nilai'] ?? [];

            return is_array($nilai) && count($nilai) === 1 && is_scalar(reset($nilai)) ? (string) reset($nilai) : null;
        };
        $rombel = explode('-', (string) $satu('rombel'), 2);

        return [
            'tingkat' => $satu('tingkat'),
            'jurusan' => count($rombel) === 2 ? $rombel[0] : $satu('jurusan'),
            'rombel' => $rombel[1] ?? null,
        ];
    }

    private static function kelas(): QueryBuilder
    {
        return User::query()->active()->whereHas('role', fn (Builder $role) => $role->where('name', RoleName::Student->value))->toBase();
    }
}
