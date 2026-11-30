<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\ConditionStatus;
use App\Models\Asset;
use App\Support\Grafik;

class GrafikKondisiAset extends GrafikKaprog
{
    protected ?string $heading = 'Aset per kondisi';

    protected ?string $description = 'Jumlah unit aktif.';

    protected ?string $emptyStateHeading = 'Belum ada aset aktif.';

    protected ?string $emptyStateDescription = 'Grafik muncul setelah aset ditambahkan.';

    protected function hitung(): array
    {
        $jumlah = Asset::query()->toBase()->where('is_active', true)
            ->selectRaw('condition_status, count(*) AS jumlah')->groupBy('condition_status')
            ->pluck('jumlah', 'condition_status');

        $kondisi = collect(ConditionStatus::cases())->filter(fn (ConditionStatus $kondisi) => $jumlah->has($kondisi->value));

        return $kondisi->isEmpty() ? [] : [
            'labels' => $kondisi->map(fn (ConditionStatus $kondisi) => Grafik::label($kondisi->getLabel(), $jumlah[$kondisi->value]))->values()->all(),
            'datasets' => [[
                'label' => 'Unit aset',
                'data' => $kondisi->map(fn (ConditionStatus $kondisi) => (int) $jumlah[$kondisi->value])->values()->all(),
                'backgroundColor' => $kondisi->map(fn (ConditionStatus $kondisi) => Grafik::warna($kondisi->getColor()))->values()->all(),
                'borderWidth' => 0,
            ]],
        ];
    }
}
