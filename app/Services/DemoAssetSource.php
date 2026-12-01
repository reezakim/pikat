<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetType;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Location;
use App\Models\Manufacturer;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Membaca docs/seed/demo_assets.csv apa adanya. Serial selalu kosong (BR-002). */
class DemoAssetSource
{
    /** @return array<int, array<string, string>> */
    public function rows(): array
    {
        $path = base_path('docs/seed/demo_assets.csv');
        $handle = fopen($path, 'r');

        if ($handle === false) {
            throw new RuntimeException("Berkas data demo tidak bisa dibuka: {$path}");
        }

        $header = fgetcsv($handle, escape: '');
        $rows = [];

        while (($values = fgetcsv($handle, escape: '')) !== false) {
            if ($values === [null]) {
                continue;
            }

            $row = array_combine($header, $values);

            if ($row['serial_number'] !== '') {
                throw new RuntimeException("{$row['inventory_number']}: kolom serial_number harus kosong.");
            }

            $rows[] = $row;
        }

        fclose($handle);

        return $rows;
    }

    /** @return array<int, string> */
    public function inventoryNumbers(): array
    {
        return array_column($this->rows(), 'inventory_number');
    }

    /** Membuat atau mengembalikan aset demo ke keadaan di CSV. Aman dijalankan berulang. */
    public function sync(): int
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Data demo tidak boleh ditanam di production.');
        }

        return DB::transaction(function (): int {
            $rows = $this->rows();

            $items = [];

            foreach ($rows as $row) {
                $items[$this->kindKey($row)] ??= $this->catalogItem($row, $rows)->id;

                Asset::updateOrCreate(['inventory_number' => $row['inventory_number']], [
                    'catalog_item_id' => $items[$this->kindKey($row)],
                    'location_id' => $this->location($row['location'])->id,
                    'serial_number' => null,
                    'condition_status' => $row['condition_status'],
                    'operational_status' => $row['operational_status'],
                    'acquired_period' => $row['year_acquired'],
                    'source_reference' => $row['source_reference'],
                    'notes' => $row['notes'],
                    'is_active' => true,
                ])->forceFill(['needs_verification' => false, 'source_unit' => null])->save();
            }

            return count($rows);
        });
    }

    /**
     * Jenis demo berstruktur lama diubah di tempat, supaya foto, batas jam, dan nomornya tetap
     * dan tidak ada jenis kosong yang tertinggal. Hanya bila semua unitnya memang unit demo jenis ini.
     *
     * @param  array<string, string>  $row
     * @param  array<int, array<string, string>>  $rows
     */
    private function catalogItem(array $row, array $rows): CatalogItem
    {
        $type = AssetType::resolve(Category::firstOrCreate(['name' => $row['category']])->id, $row['tipe']);
        $attributes = [
            'type_id' => $type->id,
            'manufacturer_id' => $row['manufacturer'] === '' ? null : Manufacturer::resolve($row['manufacturer'])->id,
            'model' => $row['model'],
            'specification' => $row['specification'] === '' ? null : $row['specification'],
        ];
        $identity = CatalogItem::identityKey($type->id, $attributes['manufacturer_id'], $attributes['model'], $attributes['specification']);

        if ($item = CatalogItem::query()->where('identity_key', $identity)->first()) {
            return $item;
        }

        $numbers = array_column(array_filter($rows, fn (array $other): bool => $this->kindKey($other) === $this->kindKey($row)), 'inventory_number');
        $old = CatalogItem::query()->whereNull('type_id')
            ->whereRelation('assets', 'inventory_number', $row['inventory_number'])
            ->whereDoesntHave('assets', fn ($assets) => $assets->whereNotIn('inventory_number', $numbers))
            ->first();

        if ($old !== null) {
            $old->update($attributes);

            return $old;
        }

        return CatalogItem::create($attributes);
    }

    /** @param  array<string, string>  $row */
    private function kindKey(array $row): string
    {
        return implode("\n", [$row['category'], $row['tipe'], $row['manufacturer'], $row['model'], $row['specification']]);
    }

    private function location(string $path): Location
    {
        $location = null;

        foreach (explode(' > ', $path) as $name) {
            $location = Location::firstOrCreate(['name' => $name, 'parent_id' => $location?->id]);
        }

        return $location;
    }
}
