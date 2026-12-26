<?php

namespace App\Filament\Admin\Actions;

use App\Enums\FollowUpStatus;
use App\Filament\Support\Jalankan;
use App\Filament\Support\TurDemo;
use App\Models\FollowUp;
use App\Services\FollowUps;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/** Aksi kasus kerusakan. Record-nya FollowUp. */
class FollowUpActions
{
    public static function forward(): Action
    {
        return self::base('teruskan')
            ->label('Teruskan ke Kaprog')
            ->extraAttributes(fn (?FollowUp $record): array => TurDemo::tandaPinjaman('aksi-teruskan', $record?->borrowingItem?->borrowing_id))
            ->extraModalWindowAttributes(fn (?FollowUp $record): array => TurDemo::tandaPinjaman('jendela-teruskan', $record?->borrowingItem?->borrowing_id))
            ->icon(Heroicon::PaperAirplane)
            ->visible(fn (?FollowUp $record): bool => $record?->status === FollowUpStatus::Open && Gate::allows('forward', $record))
            ->modalHeading('Teruskan ke Kaprog')
            ->modalDescription(fn (FollowUp $record): string => "Catatan kerusakan: {$record->damage_notes}")
            ->schema([
                Textarea::make('note')->label('Catatan tambahan (opsional)')->maxLength(1000)->rows(3)
                    ->helperText('Dibaca Kaprog dan Admin. Peminjam tidak melihatnya.'),
            ])
            ->modalSubmitActionLabel('Teruskan')
            ->action(fn (Action $action, FollowUp $record, array $data, FollowUps $followUps) => Jalankan::aksi(
                $action,
                fn () => $followUps->forward($record, auth()->user(), $data['note'] ?? null),
                'Laporan diteruskan',
                'Kaprog yang menindaklanjuti.',
            ));
    }

    public static function message(): Action
    {
        return self::base('kirimPesan')
            ->label('Kirim pesan')
            ->extraAttributes(fn (?FollowUp $record): array => TurDemo::tandaPinjaman('aksi-kirim-pesan', $record?->borrowingItem?->borrowing_id))
            ->extraModalWindowAttributes(fn (?FollowUp $record): array => TurDemo::tandaPinjaman('jendela-kirim-pesan', $record?->borrowingItem?->borrowing_id))
            ->icon(Heroicon::Envelope)
            ->visible(fn (?FollowUp $record): bool => (bool) $record?->isWithKaprog() && Gate::allows('handle', $record))
            ->modalHeading(fn (FollowUp $record): string => "Kirim pesan ke {$record->student->name}")
            ->schema([
                Textarea::make('body')->label('Pesan')->markAsRequired()->rule('required')->maxLength(2000)->rows(5)
                    ->validationMessages(['required' => 'Isi pesan wajib diisi.'])
                    ->helperText('Peminjam membaca pesan ini di menu Pesan dan tidak bisa membalas.'),
            ])
            ->modalSubmitActionLabel('Kirim')
            ->action(fn (Action $action, FollowUp $record, array $data, FollowUps $followUps) => Jalankan::aksi(
                $action,
                fn () => $followUps->sendMessage($record, auth()->user(), $data['body']),
                'Pesan terkirim',
            ));
    }

    public static function writeOff(): Action
    {
        return self::base('tutup')
            ->label('Tutup tanpa perbaikan')
            ->icon(Heroicon::NoSymbol)
            ->color('danger')
            ->outlined()
            ->visible(fn (?FollowUp $record): bool => (bool) $record?->isWithKaprog() && Gate::allows('handle', $record))
            ->modalHeading('Tutup tanpa perbaikan')
            ->modalDescription('Aset menjadi tidak dapat dipakai dan kasus ditutup. Riwayatnya tetap tersimpan.')
            ->schema([
                Textarea::make('reason')->label('Alasan penutupan')->markAsRequired()->rule('required')->maxLength(1000)->rows(3)
                    ->validationMessages(['required' => 'Alasan penutupan wajib diisi.']),
            ])
            ->modalSubmitActionLabel('Tutup kasus')
            ->action(fn (Action $action, FollowUp $record, array $data, FollowUps $followUps) => Jalankan::aksi(
                $action,
                fn () => $followUps->writeOff($record, auth()->user(), $data['reason']),
                'Kasus ditutup',
            ));
    }

    private static function base(string $name): Action
    {
        return Action::make($name)
            ->button()
            ->modalWidth(Width::Large)
            ->after(function (FollowUp $record, Component $livewire): void {
                $record->refresh();
                $livewire->dispatch(BorrowingActions::REFRESH_EVENT);
            });
    }
}
