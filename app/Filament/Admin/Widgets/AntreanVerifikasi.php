<?php

namespace App\Filament\Admin\Widgets;

use App\Enums\ConditionStatus;
use App\Enums\OperationalStatus;
use App\Filament\Admin\Actions\AssetActions;
use App\Filament\Support\FotoBarang;
use App\Models\Asset;
use App\Support\PohonLokasi;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Aset yang kondisinya belum dipastikan secara fisik. */
class AntreanVerifikasi extends Antrean
{
    private ?PohonLokasi $pohon = null;

    public function table(Table $table): Table
    {
        $like = '%'.addcslashes(trim((string) $this->cari), '%_\\').'%';

        $query = Asset::query()
            ->where('needs_verification', true)->where('assets.is_active', true)
            ->where(fn (Builder $query) => $query->where('inventory_number', 'ilike', $like)
                ->orWhereHas('catalogItem', fn (Builder $item) => $item->where('name', 'ilike', $like)))
            ->with(['photo', 'catalogItem.coverPhoto'])
            ->orderBy('inventory_number');

        return $this->siapkan($table, $query, 'Perlu verifikasi', 'Tidak ada aset yang perlu diverifikasi', 'Aset impor yang kondisinya belum dipastikan muncul di sini.')
            ->recordActions([AssetActions::verifikasi()->button()]);
    }

    /** @param  Asset  $record */
    protected function baris(Model $record): array
    {
        $status = fn (OperationalStatus|ConditionStatus $satu): array => ['teks' => $satu->getLabel(), 'warna' => $satu->getColor(), 'ikon' => $satu->getIcon()];

        return [
            'foto' => FotoBarang::url($record->displayPhoto()),
            'kotak' => true,
            'judul' => $this->namaJenis($record->catalogItem),
            'nomor' => $record->inventory_number,
            'catatan' => 'Lokasi: '.$this->pohon()->nama($record->location_id),
            'lencana' => [$status($record->condition_status), $status($record->operational_status)],
        ];
    }

    /** Dipakai bersama semua baris, jadi nama lokasi tidak menambah kueri per baris. */
    private function pohon(): PohonLokasi
    {
        return $this->pohon ??= new PohonLokasi;
    }
}
