<?php

namespace App\Filament\Admin\Filters;

use App\Filament\Admin\Resources\UserResource;
use App\Support\Kelas;
use Closure;
use Filament\Forms\Components\ToggleButtons;
use Filament\Tables\Filters\BaseFilter;
use Filament\Tables\Filters\Filter;
use Illuminate\Database\Eloquent\Builder;
use stdClass;

/** Filter kelas di menu Pengguna. Filter yang berbeda digabung dengan DAN, pilihan dalam satu filter dengan ATAU. */
class ClassFilters
{
    /** @return array<int, BaseFilter> */
    public static function semua(): array
    {
        return [
            self::tombol(
                'tingkat',
                'Tingkat',
                fn (): array => array_combine(Kelas::TINGKAT, array_map(strval(...), Kelas::TINGKAT)),
                fn (Builder $query, array $pilihan) => $query->whereIn('tingkat', array_intersect(Kelas::TINGKAT, $pilihan)),
            ),
            self::tombol(
                'jurusan',
                'Jurusan',
                fn (): array => UserResource::getEloquentQuery()->toBase()->whereNotNull('jurusan')
                    ->distinct()->orderBy('jurusan')->pluck('jurusan', 'jurusan')->all(),
                fn (Builder $query, array $pilihan) => $query->whereIn('jurusan', $pilihan),
            ),
            self::tombol(
                'rombel',
                'Rombel',
                fn (): array => UserResource::getEloquentQuery()->toBase()->whereNotNull('rombel')
                    ->groupBy('jurusan', 'rombel')->orderBy('jurusan')->orderByRaw('length(rombel)')->orderBy('rombel')
                    ->get(['jurusan', 'rombel'])
                    ->mapWithKeys(fn (stdClass $baris): array => ["{$baris->jurusan}-{$baris->rombel}" => "{$baris->jurusan} {$baris->rombel}"])
                    ->all(),
                fn (Builder $query, array $pilihan) => $query->where(function (Builder $query) use ($pilihan): void {
                    foreach ($pilihan as $satu) {
                        [$jurusan, $rombel] = [...explode('-', $satu, 2), ''];
                        $query->orWhere(fn (Builder $query) => $query->where('jurusan', $jurusan)->where('rombel', $rombel));
                    }
                }),
            ),
            Filter::make('belum_rapi')->label('Kelas belum rapi')->toggle()
                ->query(fn (Builder $query) => $query->untidyClass())
                ->excludeWhenResolvingRecord(),
        ];
    }

    private static function tombol(string $nama, string $label, Closure $opsi, Closure $saring): Filter
    {
        return Filter::make($nama)->label($label)
            ->schema([
                ToggleButtons::make('nilai')->label($label)->multiple()->inline()
                    ->options($opsi)
                    ->visible(fn (): bool => $opsi() !== []),
            ])
            ->query(function (Builder $query, array $data) use ($saring): void {
                $pilihan = self::pilihan($data);

                if ($pilihan !== []) {
                    $saring($query, $pilihan);
                }
            })
            ->indicateUsing(function (array $data) use ($label): ?string {
                $pilihan = self::pilihan($data);

                return $pilihan === [] ? null : "{$label}: ".str_replace('-', ' ', implode(', ', $pilihan));
            })
            // Akun yang kelasnya diubah tetap bisa diproses sampai aksinya selesai. Filter bukan batas izin.
            ->excludeWhenResolvingRecord();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private static function pilihan(array $data): array
    {
        $nilai = is_array($data['nilai'] ?? null) ? $data['nilai'] : [];

        return array_values(array_map(strval(...), array_filter($nilai, fn (mixed $satu): bool => is_string($satu) || is_int($satu))));
    }
}
