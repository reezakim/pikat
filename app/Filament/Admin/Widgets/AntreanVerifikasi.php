<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\ConditionStatus;
use App\Enums\OperationalStatus;
use App\Filament\Admin\Actions\AssetActions;
use App\Filament\Support\FotoBarang;
use App\Models\Asset;
use App\Support\KataCari;
use App\Support\PohonLokasi;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Aset yang kondisinya belum dipastikan secara fisik. */
class AntreanVerifikasi extends Antrean
{
    /** Kolom sela sempit dan antreannya bisa ratusan, jadi satu halaman pendek saja. */
    protected const PER_HALAMAN = 5;

    private ?PohonLokasi $pohon = null;

    protected function sebutan(): string
    {
        return 'Perlu verifikasi';
    }

    protected function nada(): string
    {
        return 'siap';
    }

    public function table(Table $table): Table
    {
        $query = Asset::query()
            ->where('needs_verification', true)->where('assets.is_active', true)
            ->with(['photo', 'catalogItem.coverPhoto', 'catalogItem.type']);

        foreach (KataCari::pisah($this->cari) as $kata) {
            $query->where(fn (Builder $query) => $query->where('inventory_number', 'ilike', KataCari::pola($kata))
                ->orWhereHas('catalogItem', fn (Builder $item) => $item->matching($kata)));
        }

        // Yang ditunggu siswa lebih dulu: tinggal diverifikasi, lalu langsung bisa dipinjam.
        $siswa = Asset::query()->openOnceVerified()->select('assets.id');
        $untukSiswa = (clone $query)->whereIn('assets.id', $siswa)->count();
        $jumlah = (clone $query)->count();
        $query->orderByRaw("assets.id in ({$siswa->toSql()}) desc", $siswa->getBindings())->orderBy('inventory_number');

        return $this->siapkan($table, $query, 'Perlu verifikasi', 'Tidak ada aset yang perlu diverifikasi', 'Aset impor yang kondisinya belum dipastikan muncul di sini.',
            $untukSiswa === 0 ? null : "({$jumlah}), {$untukSiswa} teratas untuk siswa")
            ->recordActions([AssetActions::verifikasi()->button()]);
    }

    /** @param  Asset  $record */
    protected function baris(Model $record): array
    {
        $status = fn (OperationalStatus|ConditionStatus $satu): array => ['teks' => $satu->getLabel(), 'warna' => $satu->getColor(), 'ikon' => $satu->getIcon()];

        return [
            'foto' => FotoBarang::url($record->displayPhoto(), $record->catalogItem),
            'kotak' => true,
            'judul' => $this->namaJenis($record->catalogItem),
            'nomor' => $record->inventory_number,
            'catatan' => $this->pohon()->nama($record->location_id),
            // Baik dan Tersedia adalah keadaan biasa, jadi hanya penyimpangannya yang ditulis.
            'lencana' => [
                ...($record->condition_status === ConditionStatus::Good ? [] : [$status($record->condition_status)]),
                ...($record->operational_status === OperationalStatus::Ready ? [] : [$status($record->operational_status)]),
            ],
        ];
    }

    /** Dipakai bersama semua baris, jadi nama lokasi tidak menambah kueri per baris. */
    private function pohon(): PohonLokasi
    {
        return $this->pohon ??= new PohonLokasi;
    }
}
