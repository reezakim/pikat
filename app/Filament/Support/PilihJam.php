<?php

namespace App\Filament\Support;

use Carbon\CarbonInterface;
use Filament\Forms\Components\DateTimePicker;

/**
 * Pengatur waktu kembali: pilihan lama, penggeser, dan tombol 15 menit.
 *
 * Nilai, zona waktu, dan validasinya tetap milik DateTimePicker. Yang diganti hanya tampilannya, di public/js/pikat-jam.js.
 */
class PilihJam extends DateTimePicker
{
    protected string $view = 'filament.isian.pilih-jam';

    /** @var array<int, string> menit => label */
    protected array $lama = [];

    protected ?CarbonInterface $dari = null;

    /** @param  array<int, string>  $lama */
    public function lama(array $lama): static
    {
        $this->lama = $lama;

        return $this;
    }

    public function dari(?CarbonInterface $dari): static
    {
        $this->dari = $dari;

        return $this;
    }

    /** @return array{sekarang: int, dari: ?int, lama: array<int, array{menit: int, label: string}>} */
    public function getPengaturan(): array
    {
        return [
            'sekarang' => self::jamDinding(now()),
            'dari' => $this->dari === null ? null : self::jamDinding($this->dari),
            'lama' => collect($this->lama)->map(fn (string $label, int $menit): array => ['menit' => $menit, 'label' => $label])->values()->all(),
        ];
    }

    /** Jam dinding WIB sebagai milidetik, supaya zona waktu perangkat pengguna tidak ikut dihitung. */
    private static function jamDinding(CarbonInterface $waktu): int
    {
        $lokal = $waktu->avoidMutation()->setTimezone(config('pikat.display_timezone'));

        return ($lokal->getTimestamp() + $lokal->getOffset()) * 1000;
    }
}
