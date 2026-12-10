<?php

namespace App\Filament\Survei;

use App\Models\SurveyResponse;
use App\Models\User;
use App\Support\Survei\EksporSurvei;
use App\Support\Survei\GerbangSurvei;
use App\Support\Survei\RingkasanSurvei;
use App\Support\Survei\Sus;
use App\Support\Waktu;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use UnitEnum;

/**
 * Hasil survei evaluasi untuk Admin (menu Laporan). Ringkasan dan ekspor mengikuti filter tabel.
 * Didaftarkan di panel admin hanya bila survei menyala (AdminPanelProvider).
 */
class Masukan extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $title = 'Masukan';

    protected static ?string $slug = 'masukan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|UnitEnum|null $navigationGroup = 'Laporan';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.survei.masukan';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return GerbangSurvei::aktif() && $user instanceof User && $user->can('viewAny', SurveyResponse::class);
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Hasil survei evaluasi dari dalam aplikasi dan dari Tally. Ringkasan dan ekspor mengikuti filter tabel.';
    }

    /** @return array<string, mixed> */
    public function ringkasan(): array
    {
        return RingkasanSurvei::hitung($this->getFilteredTableQuery());
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('ekspor')->label('Ekspor CSV')->icon(Heroicon::OutlinedArrowDownTray)->outlined()
                ->action(function (): StreamedResponse {
                    $query = $this->getFilteredTableQuery();
                    $nama = 'masukan-pikat-'.now(config('pikat.display_timezone'))->format('Ymd-Hi').'.csv';

                    return response()->streamDownload(function () use ($query): void {
                        $aliran = fopen('php://output', 'wb');
                        EksporSurvei::tulis($query, $aliran);
                        fclose($aliran);
                    }, $nama, ['Content-Type' => 'text/csv; charset=UTF-8']);
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(SurveyResponse::query())
            ->columns([
                TextColumn::make('created_at')->label('Tanggal')->sortable()
                    ->formatStateUsing(fn (SurveyResponse $record): string => Waktu::tampil($record->created_at))->wrap(),
                // Di HP cukup tanggal, peran, SUS, dan tombol Lihat; sisanya ada di detail.
                TextColumn::make('sumber')->label('Sumber')->badge()->color('gray')->visibleFrom('sm')
                    ->formatStateUsing(fn (string $state): string => SurveyResponse::SUMBER[$state] ?? $state),
                TextColumn::make('peran_akun')->label('Peran')->placeholder('-')
                    ->formatStateUsing(fn (?string $state): string => SurveyResponse::PERAN[$state] ?? '-'),
                TextColumn::make('skor_sus')->label('SUS')->sortable()->placeholder('-')
                    ->formatStateUsing(fn (?float $state): string => Sus::tampil($state)),
                TextColumn::make('nps')->label('NPS')->sortable()->placeholder('-')->visibleFrom('md'),
                TextColumn::make('hasil_uji')->label('Hasil uji coba')->placeholder('-')->visibleFrom('md')
                    ->formatStateUsing(fn (?string $state): string => SurveyResponse::HASIL[$state] ?? '-'),
            ])
            ->filters([
                SelectFilter::make('sumber')->label('Sumber')->multiple()->options(SurveyResponse::SUMBER),
                self::tanggal(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                Action::make('lihat')->label('Lihat')->icon(Heroicon::OutlinedEye)
                    ->modalHeading('Jawaban survei')
                    ->modalContent(fn (SurveyResponse $record) => view('filament.survei.masukan-detail', ['respons' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
                    ->slideOver(),
            ])
            ->emptyStateHeading('Belum ada masukan')
            ->emptyStateDescription('Respons survei dari siswa, Toolman, dan Kaprog muncul di sini. Respons Tally lama bisa dimasukkan dengan pikat:impor-survei-tally.');
    }

    /** Rentang tanggal kalender WIB. */
    private static function tanggal(): Filter
    {
        $hari = function (mixed $nilai): ?CarbonImmutable {
            try {
                return is_string($nilai) && $nilai !== '' ? CarbonImmutable::parse($nilai, config('pikat.display_timezone')) : null;
            } catch (Throwable) {
                return null;
            }
        };

        return Filter::make('tanggal')
            ->schema([
                DatePicker::make('dari')->label('Dari tanggal'),
                DatePicker::make('sampai')->label('Sampai tanggal'),
            ])
            ->query(function (Builder $query, array $data) use ($hari): void {
                if ($dari = $hari($data['dari'] ?? null)) {
                    $query->where('created_at', '>=', $dari->startOfDay()->utc());
                }

                if ($sampai = $hari($data['sampai'] ?? null)) {
                    $query->where('created_at', '<', $sampai->addDay()->startOfDay()->utc());
                }
            })
            ->indicateUsing(function (array $data) use ($hari): array {
                $indikator = [];

                foreach (['dari' => 'Dari', 'sampai' => 'Sampai'] as $kunci => $label) {
                    if ($tanggal = $hari($data[$kunci] ?? null)) {
                        $indikator[] = Indicator::make("{$label}: ".$tanggal->translatedFormat('j M Y'))->removeField($kunci);
                    }
                }

                return $indikator;
            });
    }
}
