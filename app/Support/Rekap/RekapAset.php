<?php

namespace App\Support\Rekap;

use App\Enums\ConditionStatus;
use App\Exceptions\WorkflowException;
use App\Models\Asset;
use App\Models\Location;
use App\Models\RekapPenandaTangan;
use App\Support\Kunci;
use App\Support\PohonLokasi;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Menghitung isi rekap KIR dan KIA. Penulisan Excel ada di TulisRekap.
 *
 * Yang dihitung: semua aset aktif di lokasi itu sendiri (bukan turunannya), apa pun status operasionalnya.
 * Jumlah kuerinya tetap berapa pun banyaknya aset.
 *
 * @phpstan-type Jumlah array{jumlah: int, baik: int, kurang_baik: int, rusak: int, belum_diperiksa: int}
 */
class RekapAset
{
    /** Kelompok yang spesifikasinya dipecah menjadi nama, bahan, dan ukuran. */
    private const KELOMPOK_DIPECAH = ['Perabot', 'Media Pembelajaran'];

    private const POLA_UKURAN = '/\d\s*(cm|mm|m|meter|inci)(?!\p{L})/iu';

    private const POLA_BAHAN = '/^(kayu|besi|aluminium|plastik|kaca|stainless)(?!\p{L})/iu';

    /** Nama sheet Excel paling panjang 31 karakter, dikurangi awalan "KIR_". */
    private const PANJANG_SHEET = 27;

    /** @return array<int, string> [id => nama lengkap] lokasi yang punya aset aktif langsung di dalamnya */
    public function lokasiBeraset(): array
    {
        $berisi = $this->aset()->distinct()->pluck('assets.location_id')->flip();
        $pohon = new PohonLokasi;

        return collect($pohon->urut())->filter(fn (int $id): bool => $berisi->has($id))
            ->mapWithKeys(fn (int $id): array => [$id => $pohon->nama($id)])->all();
    }

    /**
     * Dokumen siap tulis untuk satu lokasi, atau semua lokasi bila null.
     *
     * @return array<string, mixed>
     */
    public function susun(?int $lokasiId, CarbonInterface $waktu): array
    {
        $aset = $this->aset()
            ->when($lokasiId !== null, fn (Builder $query) => $query->where('assets.location_id', $lokasiId))
            ->leftJoin('asset_types', 'asset_types.id', '=', 'catalog_items.type_id')
            ->leftJoin('manufacturers', 'manufacturers.id', '=', 'catalog_items.manufacturer_id')
            ->join('categories', 'categories.id', '=', 'catalog_items.category_id')
            ->orderBy('assets.id')
            ->get([
                'assets.location_id', 'assets.serial_number', 'assets.condition_status', 'assets.acquired_period', 'assets.acquired_at',
                'catalog_items.name as nama_jenis', 'catalog_items.model', 'catalog_items.specification',
                'asset_types.name as tipe', 'manufacturers.name as pabrikan', 'categories.name as kategori',
            ]);

        if ($aset->isEmpty()) {
            throw new WorkflowException($lokasiId === null ? 'Belum ada aset aktif untuk direkap.' : 'Lokasi ini tidak punya aset aktif untuk direkap.');
        }

        $perLokasi = $aset->groupBy('location_id');
        $namaSheet = [];

        $ruangan = Location::query()->whereKey($perLokasi->keys())->get()
            ->sort(fn (Location $a, Location $b): int => strnatcasecmp(self::namaPendek($a->name), self::namaPendek($b->name)) ?: $a->id <=> $b->id)
            ->map(function (Location $lokasi) use ($perLokasi, &$namaSheet): array {
                $sheet = $namaSheet[] = self::namaSheet($lokasi, $namaSheet);
                $unit = $perLokasi[$lokasi->id]->map($this->uraikan(...));
                $resmi = mb_strtoupper(filled($lokasi->nama_resmi) ? $lokasi->nama_resmi : preg_replace('/^R\.\s*/i', 'RUANG ', $lokasi->name));

                return [
                    'lokasi_id' => $lokasi->id,
                    'sheet' => $sheet,
                    'ruangan' => $resmi,
                    'area' => filled($lokasi->nama_area) ? mb_strtoupper($lokasi->nama_area) : $resmi,
                    'luas_area' => (string) $lokasi->luas_area,
                    'kir' => $this->kir($unit),
                    'kia' => $this->kia($unit),
                    'total' => self::hitung($unit),
                ];
            })->values()->all();

        $lokal = $waktu->avoidMutation()->setTimezone(config('pikat.display_timezone'));

        return [
            'kepala' => config('pikat.rekap'),
            'tahun' => $lokal->year,
            'tahun_pelajaran' => self::tahunPelajaran($waktu),
            'penanda_tangan' => RekapPenandaTangan::semua(),
            'ruangan' => $ruangan,
        ];
    }

    /** Misal rekap-kir-kia-toolman-20261226.xlsx. */
    public function namaBerkas(?int $lokasiId, CarbonInterface $waktu): string
    {
        $bagian = $lokasiId === null ? 'semua' : (Str::slug(self::namaPendek((string) Location::query()->whereKey($lokasiId)->value('name'))) ?: "lokasi-{$lokasiId}");

        return "rekap-kir-kia-{$bagian}-".$waktu->avoidMutation()->setTimezone(config('pikat.display_timezone'))->format('Ymd').'.xlsx';
    }

    /** Tahun pelajaran dimulai 1 Juli, dihitung dalam WIB. */
    public static function tahunPelajaran(CarbonInterface $waktu): string
    {
        $lokal = $waktu->avoidMutation()->setTimezone(config('pikat.display_timezone'));
        $awal = $lokal->month >= 7 ? $lokal->year : $lokal->year - 1;

        return $awal.'/'.($awal + 1);
    }

    /** Barang habis pakai dicatat di Stok, jadi tidak ikut. */
    private function aset(): Builder
    {
        return Asset::query()->toBase()
            ->join('catalog_items', 'catalog_items.id', '=', 'assets.catalog_item_id')
            ->where('assets.is_active', true)
            ->where('catalog_items.is_consumable', false);
    }

    /** @return array<string, mixed> satu unit dengan kolom rekapnya */
    private function uraikan(object $aset): array
    {
        $kelompok = collect(config('pikat.rekap.kelompok'))
            ->first(fn (string $kelompok, string $kategori): bool => Kunci::dari($kategori) === Kunci::dari($aset->kategori), config('pikat.rekap.kelompok_lain'));
        $nama = $aset->tipe ?? $aset->nama_jenis;
        $spesifikasi = trim((string) $aset->specification);
        $ukuran = $bahan = '';

        if (in_array($kelompok, self::KELOMPOK_DIPECAH, true)) {
            [$tambahan, $bahan, $ukuran] = self::pecah($spesifikasi);
            $nama = implode(' ', [$nama, ...$tambahan]);
            $spesifikasi = implode('; ', array_filter([$bahan, $ukuran], filled(...)));
        }

        return [
            'kelompok' => $kelompok,
            'kategori' => $aset->kategori,
            'nama' => $nama,
            'merk' => implode(' ', array_filter([$aset->pabrikan, $aset->model], filled(...))),
            'pabrikan' => (string) $aset->pabrikan,
            'ukuran' => $ukuran,
            'bahan' => $bahan,
            'tahun' => self::tahun($aset->acquired_period) ?? self::tahun($aset->acquired_at),
            'spesifikasi' => $spesifikasi,
            'serial' => (string) $aset->serial_number,
            'kondisi' => $aset->condition_status,
        ];
    }

    /** @return array{list<string>, string, string} [tambahan nama, bahan, ukuran] */
    private static function pecah(string $spesifikasi): array
    {
        $nama = $bahan = $ukuran = [];

        foreach (array_filter(array_map(trim(...), explode(';', $spesifikasi)), filled(...)) as $bagian) {
            match (true) {
                preg_match(self::POLA_UKURAN, $bagian) === 1 => $ukuran[] = $bagian,
                preg_match(self::POLA_BAHAN, $bagian) === 1 => $bahan[] = $bagian,
                default => $nama[] = $bagian,
            };
        }

        return [$nama, implode('; ', $bahan), implode('; ', $ukuran)];
    }

    private static function tahun(?string $teks): ?int
    {
        return preg_match('/(?<!\d)\d{4}(?!\d)/', (string) $teks, $cocok) === 1 ? (int) $cocok[0] : null;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $unit
     * @return list<array<string, mixed>>
     */
    private function kir(Collection $unit): array
    {
        return $this->gabung($unit, ['kategori', 'nama', 'merk', 'ukuran', 'bahan', 'tahun'])
            ->map(fn (array $baris, int $urutan): array => ['no' => $urutan + 1, ...$baris])->all();
    }

    /**
     * Kelompok tanpa barang dilewati, dan nomornya tidak loncat.
     *
     * @param  Collection<int, array<string, mixed>>  $unit
     * @return list<array{no: string, nama: string, baris: list<array<string, mixed>>}>
     */
    private function kia(Collection $unit): array
    {
        return $this->gabung($unit, ['kategori', 'nama', 'merk', 'ukuran', 'bahan', 'tahun', 'spesifikasi'])
            ->groupBy('kelompok')->values()
            ->map(fn (Collection $baris, int $i): array => [
                'no' => (string) ($i + 1),
                'nama' => $baris[0]['kelompok'],
                // Teks, supaya 1.10 tidak berubah menjadi 1.1.
                'baris' => $baris->map(fn (array $satu, int $j): array => ['no' => ($i + 1).'.'.($j + 1), ...$satu])->all(),
            ])->all();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $unit  urut id aset
     * @param  list<string>  $kunci
     * @return Collection<int, array<string, mixed>>
     */
    private function gabung(Collection $unit, array $kunci): Collection
    {
        $kelompok = array_flip(config('pikat.rekap.urutan_kelompok'));

        // Pengurutan stabil: baris yang kunci urutnya sama mengikuti id aset terkecilnya.
        return $unit->groupBy(fn (array $satu): string => json_encode(array_map(fn (string $kolom) => $satu[$kolom], $kunci), JSON_THROW_ON_ERROR))
            ->map(fn (Collection $isi): array => [
                ...$isi[0],
                // Nomor seri hanya berarti bila barisnya satu unit.
                'serial' => $isi->count() === 1 ? $isi[0]['serial'] : '',
                ...self::hitung($isi),
            ])
            ->sort(fn (array $a, array $b): int => $kelompok[$a['kelompok']] <=> $kelompok[$b['kelompok']]
                ?: self::banding($a['kategori'], $b['kategori'])
                ?: self::banding($a['nama'], $b['nama'])
                // Pabrikan dulu, jadi yang tanpa pabrikan paling atas seperti di contoh sekolah.
                ?: self::banding($a['pabrikan'], $b['pabrikan'])
                ?: self::banding($a['merk'], $b['merk']))
            ->values();
    }

    private static function banding(string $a, string $b): int
    {
        return strcmp(mb_strtolower($a), mb_strtolower($b));
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $unit
     * @return Jumlah
     */
    private static function hitung(Collection $unit): array
    {
        $kondisi = $unit->countBy('kondisi');

        return [
            'jumlah' => $unit->count(),
            'baik' => $kondisi->get(ConditionStatus::Good->value, 0),
            'kurang_baik' => $kondisi->get(ConditionStatus::Fair->value, 0),
            'rusak' => $kondisi->get(ConditionStatus::Damaged->value, 0),
            'belum_diperiksa' => $kondisi->get(ConditionStatus::Unknown->value, 0),
        ];
    }

    /** Tanpa awalan "R.", misal "R.Toolman" menjadi "Toolman". */
    private static function namaPendek(string $nama): string
    {
        return trim(preg_replace('/^R\.\s*/i', '', $nama));
    }

    /**
     * Hanya huruf, angka, dan garis bawah: openspout tidak memberi tanda kutip pada nama sheet di Print_Titles.
     * Excel menganggap nama yang hanya berbeda huruf besar sebagai nama yang sama.
     *
     * @param  list<string>  $terpakai
     */
    private static function namaSheet(Location $lokasi, array $terpakai): string
    {
        $dasar = trim(preg_replace('/[^A-Za-z0-9]+/', '_', Str::ascii(self::namaPendek($lokasi->name))), '_') ?: "Lokasi_{$lokasi->id}";
        $terpakai = array_map(strtolower(...), $terpakai);
        $nama = rtrim(substr($dasar, 0, self::PANJANG_SHEET), '_');

        for ($i = 2; in_array(strtolower($nama), $terpakai, true); $i++) {
            $nama = rtrim(substr($dasar, 0, self::PANJANG_SHEET - strlen("_{$i}")), '_')."_{$i}";
        }

        return $nama;
    }
}
