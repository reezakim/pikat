<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\ConditionStatus;
use App\Enums\InspectionResult;
use App\Enums\InspectionType;
use App\Models\Inspection;
use App\Support\Grafik;

/** Definisinya sama dengan Profil peminjam. */
class GrafikMasalah extends GrafikKaprog
{
    protected ?string $heading = 'Keterlambatan dan kerusakan per bulan';

    protected ?string $description = 'Unit menurut bulan diterima kembali, 6 bulan terakhir.';

    protected ?string $emptyStateHeading = 'Tidak ada keterlambatan atau kerusakan.';

    protected ?string $emptyStateDescription = 'Grafik menghitung 6 bulan terakhir.';

    protected bool $mendatar = false;

    protected function hitung(): array
    {
        $baris = Inspection::query()->from('inspections AS kembali')->toBase()
            ->join('borrowing_items AS item', 'item.id', '=', 'kembali.borrowing_item_id')
            ->join('borrowings AS transaksi', 'transaksi.id', '=', 'item.borrowing_id')
            ->leftJoin('inspections AS awal', fn ($join) => $join->on('awal.borrowing_item_id', '=', 'item.id')
                ->where('awal.inspection_type', InspectionType::Checkout->value))
            ->where('kembali.inspection_type', InspectionType::Return->value)
            ->where('kembali.received_at', '>=', Grafik::mulai())
            ->selectRaw(Grafik::kolomBulan('kembali.received_at').' AS bulan')
            ->selectRaw('count(*) FILTER (WHERE kembali.received_at > transaksi.approved_due_at) AS terlambat')
            ->selectRaw('count(*) FILTER (WHERE kembali.overall_result = ? AND awal.condition_status IN (?, ?)) AS rusak', [
                InspectionResult::Damaged->value, ConditionStatus::Good->value, ConditionStatus::Fair->value,
            ])
            ->groupBy('bulan')->get()->keyBy('bulan');

        if ((int) $baris->sum('terlambat') + (int) $baris->sum('rusak') === 0) {
            return [];
        }

        $bulan = Grafik::bulan();
        $angka = fn (string $kolom): array => collect($bulan)->keys()->map(fn (string $kunci) => (int) ($baris[$kunci]->{$kolom} ?? 0))->all();

        return [
            'labels' => collect($bulan)->map(fn (string $nama, string $kunci) => [
                $nama,
                'Telat: '.($baris[$kunci]->terlambat ?? 0),
                'Rusak: '.($baris[$kunci]->rusak ?? 0),
            ])->values()->all(),
            'datasets' => [
                ['label' => 'Terlambat', 'data' => $angka('terlambat'), 'backgroundColor' => Grafik::PERINGATAN, 'borderWidth' => 0],
                ['label' => 'Rusak', 'data' => $angka('rusak'), 'backgroundColor' => Grafik::BAHAYA, 'borderWidth' => 0],
            ],
        ];
    }
}
