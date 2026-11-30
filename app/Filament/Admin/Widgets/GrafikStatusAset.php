<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\OperationalStatus;
use App\Models\Asset;
use App\Support\Grafik;

class GrafikStatusAset extends GrafikKaprog
{
    protected ?string $heading = 'Aset per status';

    protected ?string $description = 'Jumlah unit aktif.';

    protected ?string $emptyStateHeading = 'Belum ada aset aktif.';

    protected ?string $emptyStateDescription = 'Grafik muncul setelah aset ditambahkan.';

    protected function hitung(): array
    {
        $jumlah = Asset::query()->toBase()->where('is_active', true)
            ->selectRaw('operational_status, count(*) AS jumlah')->groupBy('operational_status')
            ->pluck('jumlah', 'operational_status');

        $status = collect(OperationalStatus::cases())->filter(fn (OperationalStatus $status) => $jumlah->has($status->value));

        return $status->isEmpty() ? [] : [
            'labels' => $status->map(fn (OperationalStatus $status) => Grafik::label($status->getLabel(), $jumlah[$status->value]))->values()->all(),
            'datasets' => [[
                'label' => 'Unit aset',
                'data' => $status->map(fn (OperationalStatus $status) => (int) $jumlah[$status->value])->values()->all(),
                'backgroundColor' => $status->map(fn (OperationalStatus $status) => Grafik::warna($status->getColor()))->values()->all(),
                'borderWidth' => 0,
            ]],
        ];
    }
}
