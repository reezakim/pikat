<?php

namespace App\Support;

use App\Models\Asset;
use App\Models\Location;
use Illuminate\Support\Collection;

/**
 * Lokasi bertingkat di memori: nama lengkap, turunan, dan jumlah aset.
 *
 * Satu kueri untuk lokasi dan satu kueri agregat untuk jumlah, berapa pun banyaknya lokasi.
 */
class PohonLokasi
{
    /** @var Collection<int, Location>|null */
    private ?Collection $lokasi = null;

    /** @var array<int, list<int>>|null */
    private ?array $anak = null;

    /** @var array<int, int>|null */
    private ?array $jumlahLangsung = null;

    /** Misal "Area TKJ > R. Toolman". */
    public function nama(int $id): string
    {
        $bagian = [];

        // Lokasi yang sudah dilewati tidak diulang, jadi induk yang melingkar tidak membuat macet.
        while (($lokasi = $this->lokasi()->get($id)) !== null && ! isset($bagian[$id])) {
            $bagian[$id] = $lokasi->name;
            $id = (int) $lokasi->parent_id;
        }

        return $bagian === [] ? '-' : implode(' > ', array_reverse($bagian));
    }

    /** @return list<int> lokasi itu sendiri dan semua turunannya */
    public function denganTurunan(int $id): array
    {
        $hasil = [];
        $antre = [$id];

        while ($antre !== []) {
            $sekarang = array_pop($antre);

            if (! isset($hasil[$sekarang])) {
                $hasil[$sekarang] = true;
                array_push($antre, ...($this->anak()[$sekarang] ?? []));
            }
        }

        return array_keys($hasil);
    }

    public function jumlah(int $id): int
    {
        return array_sum(array_intersect_key($this->jumlahLangsung(), array_flip($this->denganTurunan($id))));
    }

    public function jumlahSemua(): int
    {
        return array_sum($this->jumlahLangsung());
    }

    /** @return list<int> lokasi aktif, urut nama lengkap */
    public function aktif(): array
    {
        return array_values(array_filter($this->urut(), fn (int $id): bool => $this->lokasi()[$id]->is_active));
    }

    /** @return list<int> semua lokasi, urut nama lengkap */
    public function urut(): array
    {
        return $this->lokasi()->keys()
            ->sortBy(fn (int $id): string => mb_strtolower($this->nama($id)), SORT_NATURAL)
            ->values()->all();
    }

    /** @return Collection<int, Location> */
    private function lokasi(): Collection
    {
        return $this->lokasi ??= Location::query()->get(['id', 'parent_id', 'name', 'is_active'])->keyBy('id')->toBase();
    }

    /** @return array<int, list<int>> */
    private function anak(): array
    {
        return $this->anak ??= $this->lokasi()->whereNotNull('parent_id')->groupBy('parent_id')
            ->map(fn (Collection $anak): array => $anak->pluck('id')->all())->all();
    }

    /** @return array<int, int> */
    private function jumlahLangsung(): array
    {
        return $this->jumlahLangsung ??= Asset::query()->toBase()
            ->selectRaw('location_id, count(*) as jumlah')->groupBy('location_id')
            ->pluck('jumlah', 'location_id')->map(fn ($jumlah): int => (int) $jumlah)->all();
    }
}
