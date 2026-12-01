<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Enums\TrackingMode;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\StockBalance;
use App\Support\CsvBerkas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Stok demo dari docs/seed/demo_stok_dari_kir.csv, dengan kolom yang sama seperti pikat:impor-stok ditambah peran_demo.
 *
 * Dikenali dari rujukan stok awalnya yang diawali DATA DEMO, jadi tetap dikembalikan walau diubah lewat layar,
 * dan stok nyata dari baris KIR yang sama tidak tersentuh.
 */
class DemoStockSource
{
    public const FILE = 'docs/seed/demo_stok_dari_kir.csv';

    public const MARK = 'DATA DEMO';

    /** Awalan peran yang ambangnya diisi, supaya antrean Stok menipis terisi. */
    private const THRESHOLDS = ['Stok habis' => 1, 'Stok menipis' => 1];

    private const OLD_REFERENCE = 'DEMO-STOK-%';

    public function __construct(private StockService $stock) {}

    /**
     * Panggil setelah transaksi demo dihapus.
     *
     * @return array<string, int> [peran => catalog_item_id]
     */
    public function sync(): array
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Data demo tidak boleh ditanam di production.');
        }

        return DB::transaction(function (): array {
            $ids = [];

            foreach ($this->rows() as $row) {
                $ids[$row['peran_demo']] = $this->restore($row);
            }

            // Jenis dari sumber demo lama diarsipkan, tidak dihapus.
            CatalogItem::query()->whereIn('id', DB::table('stock_movements')->where('type', StockMovementType::Initial->value)
                ->where('source_reference', 'like', self::OLD_REFERENCE)->select('catalog_item_id'))->update(['is_active' => false]);

            return $ids;
        });
    }

    /** @return Builder<CatalogItem> jenis bertanda demo, termasuk dari sumber demo lama */
    public function items(): Builder
    {
        return CatalogItem::query()->whereIn('id', DB::table('stock_movements')->where('type', StockMovementType::Initial->value)
            ->where(fn ($query) => $query->where('source_reference', 'like', self::MARK.': %')->orWhere('source_reference', 'like', self::OLD_REFERENCE))
            ->select('catalog_item_id'));
    }

    /** @return list<array<string, string>> */
    public function rows(): array
    {
        $csv = is_readable(base_path(self::FILE)) ? file_get_contents(base_path(self::FILE)) : false;

        if ($csv === false) {
            throw new RuntimeException('Berkas data demo tidak bisa dibuka: '.self::FILE);
        }

        return array_map(function (array $row): array {
            $values = $row['values'];

            if ($row['error'] !== null || in_array('', [$values['nama'], $values['satuan'], $values['kategori'], $values['source_reference']], true)
                || ! ctype_digit($values['banyak'])) {
                throw new RuntimeException(self::FILE." baris {$row['line']}: ".($row['error'] ?? 'isian wajib kosong atau banyak bukan angka').'.');
            }

            return [...$values, 'keterangan_kemasan' => $row['raw']['keterangan_kemasan']];
        }, CsvBerkas::baca($csv, [...StockImport::COLUMNS, 'peran_demo']));
    }

    /** @param  array<string, string>  $row */
    private function restore(array $row): int
    {
        $reference = self::MARK.': '.$row['source_reference'];
        $id = DB::table('stock_movements')->where('type', StockMovementType::Initial->value)
            ->where('source_reference', $reference)->value('catalog_item_id');

        $item = $id === null ? new CatalogItem : CatalogItem::query()->findOrFail($id);
        $item->fill([
            'name' => $row['nama'],
            'category_id' => Category::query()->firstOrCreate(['name' => $row['kategori']])->id,
            'manufacturer_id' => $row['merek'] === '' ? null : Manufacturer::resolve($row['merek'])->id,
            // Katalog tidak punya kolom catatan. Tandanya juga membedakan dari jenis hasil impor nyata.
            'specification' => trim(self::MARK.'. '.$row['spesifikasi']),
            'tracking_mode' => TrackingMode::Quantity,
            'unit' => $row['satuan'],
            'is_borrowable' => true,
            'is_consumable' => true,
            'is_returnable' => false,
            'is_active' => true,
            'low_stock_threshold' => $this->threshold($row['peran_demo']),
            'max_per_request' => null,
        ])->save();

        // Khusus data demo, pergerakannya diulang dari awal. Model menolak penghapusan, jadi lewat tabel.
        DB::table('stock_movements')->where('catalog_item_id', $item->id)->delete();

        StockBalance::query()->firstOrNew(['catalog_item_id' => $item->id])->forceFill([
            'location_id' => $row['lokasi'] === '' ? null : DemoAssetSource::location($row['lokasi'])->id,
            'quantity' => 0,
            'unit' => $row['satuan'],
            'unit_note' => trim($row['keterangan_kemasan']) === '' ? null : $row['keterangan_kemasan'],
        ])->save();

        $this->stock->post($this->stock->lock([$item->id])->firstOrFail(), StockMovementType::Initial, (int) $row['banyak'], null, [
            'source_reference' => $reference,
            'acquired_period' => $row['tahun'] === '' ? null : $row['tahun'],
            'note' => self::MARK,
        ]);

        return $item->id;
    }

    private function threshold(string $role): ?int
    {
        foreach (self::THRESHOLDS as $prefix => $threshold) {
            if (str_starts_with($role, $prefix)) {
                return $threshold;
            }
        }

        return null;
    }
}
