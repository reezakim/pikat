<?php

namespace App\Filament\Admin\Actions;

use App\Enums\ExtensionStatus;
use App\Filament\Support\IsianTenggat;
use App\Filament\Support\Jalankan;
use App\Models\DueExtension;
use App\Services\DueExtensionService;
use App\Support\Waktu;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/** Keputusan tambah waktu. Record-nya DueExtension. */
class ExtensionActions
{
    public static function approve(): Action
    {
        return self::base('setujuiTambahWaktu')
            ->label('Setujui')
            ->icon(Heroicon::Check)
            ->modalHeading('Setujui tambah waktu')
            ->fillForm(fn (DueExtension $record): array => ['granted_due_at' => $record->requested_due_at])
            ->schema(fn (DueExtension $record): array => [
                IsianTenggat::buat(
                    'granted_due_at',
                    __('peminjaman.waktu_kembali_baru'),
                    'Awalnya sama dengan yang diminta siswa.',
                    $record->previous_due_at,
                ),
            ])
            ->modalSubmitActionLabel('Setujui')
            ->action(fn (Action $action, DueExtension $record, array $data, DueExtensionService $extensions) => Jalankan::aksi(
                $action,
                fn () => $extensions->approve($record, auth()->user(), Carbon::parse($data['granted_due_at'], 'UTC')),
                'Tambah waktu disetujui',
                __('peminjaman.tambah_waktu_disetujui'),
            ));
    }

    public static function reject(): Action
    {
        return self::base('tolakTambahWaktu')
            ->label('Tolak')
            ->icon(Heroicon::XMark)
            ->color('danger')
            ->outlined()
            ->modalHeading('Tolak tambah waktu')
            ->schema([
                Textarea::make('reason')
                    ->label('Alasan penolakan')
                    ->markAsRequired()
                    ->rule('required')
                    ->maxLength(1000)
                    ->rows(3)
                    ->validationMessages(['required' => 'Alasan penolakan wajib diisi supaya siswa tahu langkah berikutnya.'])
                    ->helperText(__('peminjaman.bantuan_tolak_tambah_waktu')),
            ])
            ->modalSubmitActionLabel('Tolak')
            ->action(fn (Action $action, DueExtension $record, array $data, DueExtensionService $extensions) => Jalankan::aksi(
                $action,
                fn () => $extensions->reject($record, auth()->user(), $data['reason']),
                'Tambah waktu ditolak',
                __('peminjaman.tambah_waktu_ditolak'),
            ));
    }

    private static function base(string $name): Action
    {
        return Action::make($name)
            ->button()
            ->visible(fn (?DueExtension $record): bool => $record?->status === ExtensionStatus::Pending && Gate::allows('decide', DueExtension::class))
            ->modalWidth(Width::Large)
            ->modalDescription(fn (DueExtension $record): string => __('peminjaman.modal_tambah_waktu', [
                'waktu' => Waktu::tampil($record->previous_due_at),
                'diminta' => Waktu::tampil($record->requested_due_at),
                'alasan' => $record->reason,
            ]))
            ->modalContent(fn (DueExtension $record) => view('filament.partials.ringkasan', [
                'borrowing' => $record->borrowing,
                'items' => $record->borrowing->items,
            ]))
            ->after(fn (Component $livewire) => $livewire->dispatch(BorrowingActions::REFRESH_EVENT));
    }
}
