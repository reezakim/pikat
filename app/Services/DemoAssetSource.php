<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetType;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Support\CsvBerkas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Aset demo dari docs/seed/demo_aset_dari_kir.csv, dengan kolom yang sama seperti pikat:impor-aset ditambah peran_demo.
 *
 * Nomornya DEMO-001 dan seterusnya menurut urutan baris, dan catatannya diawali DATA DEMO. source_unit selalu kosong,
 * jadi impor nyata dari baris KIR yang sama tidak pernah bertemu dengan aset ini.
 */
class DemoAssetSource
{
    public const FILE = 'docs/seed/demo_aset_dari_kir.csv';

    public const MARK = 'DATA DEMO. ';

    /** @var list<array<string, string>>|null */
    private ?array $rows = null;

    public function __construct(private AssetImport $import) {}

    /** @return list<array<string, string>> isi CSV, inventory_number diisi nomor demo, notes diberi tanda demo */
    public function rows(): array
    {
        if ($this->rows !== null) {
            return $this->rows;
        }

        $csv = is_readable(base_path(self::FILE)) ? file_get_contents(base_path(self::FILE)) : false;

        if ($csv === false) {
            throw new RuntimeException('Berkas data demo tidak bisa dibuka: '.self::FILE);
        }

        $rows = CsvBerkas::baca($csv, [...AssetImport::COLUMNS, 'peran_demo']);
        $units = array_count_values(array_map($this->import->unitKey(...), $rows));

        return $this->rows = array_map(function (array $row, int $index) use ($units): array {
            if ($reason = $row['error'] ?? $this->import->rowError($row, $units)) {
                throw new RuntimeException(self::FILE." baris {$row['line']}: {$reason}.");
            }

            return [
                ...$row['values'],
                'source_reference' => $row['raw']['source_reference'],
                'notes' => self::MARK.$row['raw']['notes'],
                'inventory_number' => sprintf('DEMO-%03d', $index + 1),
            ];
        }, $rows, array_keys($rows));
    }

    /** @return list<string> */
    public function inventoryNumbers(): array
    {
        return array_column($this->rows(), 'inventory_number');
    }

    /** Nomor unit pertama untuk satu peran. */
    public function numberFor(string $role): string
    {
        foreach ($this->rows() as $row) {
            if ($row['peran_demo'] === $role) {
                return $row['inventory_number'];
            }
        }

        throw new RuntimeException('Peran demo "'.$role.'" tidak ada di '.self::FILE.'.');
    }

    /** @return Builder<Asset> aset bertanda demo, termasuk dari sumber demo lama */
    public function assets(): Builder
    {
        return Asset::query()->where(fn (Builder $query) => $query
            ->whereIn('inventory_number', $this->inventoryNumbers())
            ->orWhere(fn (Builder $query) => $query->whereNull('source_unit')->where('notes', 'like', rtrim(self::MARK).'%')));
    }

    /** Membuat atau mengembalikan aset demo ke keadaan di CSV. Aman dijalankan berulang. */
    public function sync(): int
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Data demo tidak boleh ditanam di production.');
        }

        return DB::transaction(function (): int {
            $rows = $this->rows();

            if (Asset::query()->whereIn('inventory_number', $this->inventoryNumbers())->whereNotNull('source_unit')->exists()) {
                throw new RuntimeException('Nomor DEMO- sudah dipakai aset hasil impor.');
            }

            foreach ($rows as $row) {
                $item = $this->catalogItem($row);

                Asset::updateOrCreate(['inventory_number' => $row['inventory_number']], [
                    'catalog_item_id' => $item->id,
                    'location_id' => $this->location($row['location'])->id,
                    'serial_number' => null,
                    'condition_status' => $row['condition_status'],
                    'operational_status' => $row['operational_status'],
                    'acquired_period' => $row['year_acquired'] === '' ? null : $row['year_acquired'],
                    'source_reference' => $row['source_reference'],
                    'notes' => $row['notes'],
                    'is_active' => true,
                ])->forceFill([
                    'needs_verification' => $this->import->needsVerification($row, ['unidentified' => $item->load('type')->requiresVerification()]),
                    'khusus_guru' => false,
                    'source_unit' => null,
                ])->save();
            }

            $this->reopenKinds();

            return count($rows);
        });
    }

    /**
     * Aset dari sumber demo lama diarsipkan, tidak dihapus. Panggil setelah transaksi demo dihapus.
     *
     * @return int jumlah yang baru diarsipkan
     */
    public function retireOld(): int
    {
        $old = $this->assets()->whereNotIn('inventory_number', $this->inventoryNumbers())->where('is_active', true)->get();

        foreach ($old as $asset) {
            // Status dari transaksi yang sudah dihapus tidak boleh tertinggal.
            $asset->update(['is_active' => false, ...($asset->operational_status->isWorkflowManaged() ? ['operational_status' => 'ready'] : [])]);
        }

        // Jenis yang hanya berisi unit demo lama tidak tampil lagi ke siswa.
        CatalogItem::query()->whereKey($old->pluck('catalog_item_id')->unique())
            ->whereDoesntHave('assets', fn (Builder $assets) => $assets->where('assets.is_active', true))
            ->whereDoesntHave('assets', fn (Builder $assets) => $assets->whereNotIn('assets.id', $this->assets()->select('id')))
            ->update(['is_active' => false]);

        return $old->count();
    }

    /** Jenis yang semua unitnya demo kembali bisa dipinjam. Jenis yang dipakai bersama aset nyata tidak disentuh. */
    private function reopenKinds(): void
    {
        $demo = Asset::query()->whereIn('inventory_number', $this->inventoryNumbers());

        CatalogItem::query()->whereIn('id', (clone $demo)->select('catalog_item_id'))
            ->whereDoesntHave('assets', fn (Builder $assets) => $assets->whereNotIn('assets.id', $this->assets()->select('id')))
            ->update(['is_active' => true, 'is_borrowable' => true]);
    }

    /** @param  array<string, string>  $row */
    private function catalogItem(array $row): CatalogItem
    {
        $type = AssetType::resolve(Category::firstOrCreate(['name' => $row['category']])->id, $row['tipe']);
        $attributes = [
            'type_id' => $type->id,
            'manufacturer_id' => $row['manufacturer'] === '' ? null : Manufacturer::resolve($row['manufacturer'])->id,
            'model' => $row['model'],
            'specification' => $row['specification'] === '' ? null : $row['specification'],
        ];

        return CatalogItem::query()
            ->where('identity_key', CatalogItem::identityKey($type->id, $attributes['manufacturer_id'], $attributes['model'], $attributes['specification']))
            ->first() ?? CatalogItem::create([...$attributes, 'is_borrowable' => true]);
    }

    public static function location(string $path): Location
    {
        $location = null;

        foreach (array_map(trim(...), explode('>', $path)) as $name) {
            $location = Location::firstOrCreate(['name' => $name, 'parent_id' => $location?->id]);
        }

        return $location;
    }
}
