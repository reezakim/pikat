<?php

namespace App\Filament\Admin\Actions;

use App\Enums\PeranPenandaTangan;
use App\Filament\Admin\Resources\AssetResource\Pages\ManageAssets;
use App\Filament\Support\Jalankan;
use App\Models\Asset;
use App\Models\RekapPenandaTangan;
use App\Services\PenandaTanganRekap;
use App\Support\Rekap\RekapAset;
use App\Support\Rekap\TulisRekap;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Rekap KIR dan KIA di menu Aset. */
class RekapActions
{
    private const SEMUA = 'semua';

    private const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /** Hanya membaca, jadi Kaprog juga boleh. */
    public static function unduh(): Action
    {
        return Action::make('rekapKirKia')
            ->label('Rekap KIR/KIA')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->outlined()
            ->visible(fn (): bool => Gate::allows('viewAny', Asset::class))
            ->modalHeading('Unduh rekap KIR dan KIA')
            ->modalDescription('Satu berkas Excel siap cetak, sepasang lembar KIR dan KIA untuk tiap ruangan.')
            ->modalWidth(Width::Large)
            ->schema([
                // Pilihan di luar daftar ditolak server oleh aturan bawaan Select.
                Select::make('lokasi')->label('Ruangan')->required()->selectablePlaceholder(false)
                    ->options(fn (): array => [self::SEMUA => 'Semua ruangan'] + app(RekapAset::class)->lokasiBeraset())
                    ->default(fn (ManageAssets $livewire): int|string => self::lokasiTab($livewire)),
            ])
            ->modalSubmitActionLabel('Unduh')
            ->action(function (Action $action, array $data, RekapAset $rekap): StreamedResponse {
                Gate::authorize('viewAny', Asset::class);

                $lokasi = $data['lokasi'] === self::SEMUA ? null : (int) $data['lokasi'];
                $waktu = now();
                $isi = Jalankan::coba($action, fn (): string => TulisRekap::isi($rekap->susun($lokasi, $waktu)));

                return response()->streamDownload(function () use ($isi): void {
                    echo $isi;
                }, $rekap->namaBerkas($lokasi, $waktu), ['Content-Type' => self::XLSX]);
            });
    }

    public static function aturPenandaTangan(): Action
    {
        return Action::make('aturPenandaTangan')
            ->label('Atur penanda tangan')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->outlined()
            ->visible(fn (): bool => Gate::allows('manage', RekapPenandaTangan::class))
            ->modalHeading('Penanda tangan rekap')
            ->modalDescription('Dicetak di bawah tabel KIR dan KIA. Yang kosong dicetak sebagai titik-titik.')
            ->modalWidth(Width::Large)
            ->fillForm(fn (): array => Gate::allows('manage', RekapPenandaTangan::class) ? RekapPenandaTangan::semua() : [])
            ->schema(array_map(fn (PeranPenandaTangan $peran): Section => Section::make($peran->getLabel())
                ->statePath($peran->value)
                ->schema([
                    TextInput::make('nama')->label('Nama dan gelar')->maxLength(150)->autocomplete(false),
                    TextInput::make('nip')->label('NIP')->autocomplete(false)->extraInputAttributes(['inputmode' => 'numeric'])
                        ->helperText('18 angka, boleh memakai spasi.')
                        ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                            if (preg_match('/^[0-9]{18}$/D', (string) PenandaTanganRekap::rapikanNip((string) $value)) !== 1) {
                                $fail(PenandaTanganRekap::NIP_SALAH);
                            }
                        }),
                ]), PeranPenandaTangan::cases()))
            ->modalSubmitActionLabel('Simpan')
            ->action(fn (Action $action, array $data, PenandaTanganRekap $layanan) => Jalankan::aksi(
                $action,
                fn () => $layanan->simpan($data, auth()->user()),
                'Penanda tangan disimpan',
            ));
    }

    /** Lokasi di tab yang sedang terbuka. Lokasi induk tanpa aset langsung tidak punya lembar sendiri. */
    private static function lokasiTab(ManageAssets $livewire): int|string
    {
        $id = (int) str_replace('lokasi-', '', (string) $livewire->activeTab);

        return array_key_exists($id, app(RekapAset::class)->lokasiBeraset()) ? $id : self::SEMUA;
    }
}
