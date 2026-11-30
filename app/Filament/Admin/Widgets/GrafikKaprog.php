<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\RoleName;
use BackedEnum;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\ChartWidget;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;

/** Grafik hanya-baca untuk Kaprog dan Admin. Satu kueri agregat per grafik, Chart.js bawaan Filament. */
abstract class GrafikKaprog extends ChartWidget
{
    protected static bool $isLazy = false;

    protected static bool $isDiscovered = false;

    protected ?string $pollingInterval = '60s';

    protected ?string $maxHeight = '280px';

    protected string|BackedEnum|null $emptyStateIcon = Heroicon::OutlinedChartBar;

    protected bool $mendatar = true;

    public static function canView(): bool
    {
        $user = auth()->user();

        return (bool) $user?->is_active && $user->hasRole(RoleName::Kaprog, RoleName::Admin);
    }

    /** @return array<string, mixed> data Chart.js, atau kosong bila belum ada data */
    abstract protected function hitung(): array;

    /** Diperiksa di sini juga, supaya widget tidak bisa dipanggil langsung oleh peran lain. */
    protected function getData(): array
    {
        abort_unless(static::canView(), 403);

        return $this->hitung();
    }

    protected function getType(): string
    {
        return 'bar';
    }

    /** @return array<string, mixed> */
    protected function getOptions(): array
    {
        $angka = ['beginAtZero' => true, 'ticks' => ['precision' => 0]];

        return [
            // Harus objek, bukan false: chart.js Filament menulis ke animation.duration, dan gagal bila isinya boolean.
            'animation' => ['duration' => 0],
            'maintainAspectRatio' => false,
            'indexAxis' => $this->mendatar ? 'y' : 'x',
            'scales' => $this->mendatar ? ['x' => $angka] : ['y' => $angka],
            'plugins' => ['legend' => ['display' => true, 'position' => 'bottom']],
        ];
    }

    /** Angka yang sama untuk pembaca layar. */
    #[Unexposed]
    public function getChartAssistiveContent(): string|View|Htmlable|null
    {
        return collect($this->getCachedData()['labels'] ?? [])->map(fn (array $label): string => implode(' ', $label))->implode('; ');
    }
}
