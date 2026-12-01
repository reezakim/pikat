<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\BorrowingType;
use App\Models\Borrowing;
use App\Support\Grafik;

class GrafikPeminjaman extends GrafikKaprog
{
    protected ?string $heading = 'Peminjaman per bulan';

    protected ?string $description = 'Transaksi yang disetujui, 6 bulan terakhir.';

    protected ?string $emptyStateHeading = 'Belum ada peminjaman yang disetujui.';

    protected ?string $emptyStateDescription = 'Grafik menghitung 6 bulan terakhir.';

    protected bool $mendatar = false;

    protected function hitung(): array
    {
        $jumlah = Borrowing::query()->toBase()->where('type', BorrowingType::Loan->value)->where('approved_at', '>=', Grafik::mulai())
            ->selectRaw(Grafik::kolomBulan('approved_at').' AS bulan, count(*) AS jumlah')->groupBy('bulan')
            ->pluck('jumlah', 'bulan');

        $bulan = Grafik::bulan();

        return $jumlah->isEmpty() ? [] : [
            'labels' => collect($bulan)->map(fn (string $nama, string $kunci) => [$nama, (string) ($jumlah[$kunci] ?? 0)])->values()->all(),
            'datasets' => [[
                'label' => 'Transaksi',
                'data' => collect($bulan)->keys()->map(fn (string $kunci) => (int) ($jumlah[$kunci] ?? 0))->all(),
                'backgroundColor' => Grafik::PRIMER,
                'borderWidth' => 0,
            ]],
        ];
    }
}
