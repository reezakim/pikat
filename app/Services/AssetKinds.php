<?php

namespace App\Services;

use App\Models\AssetType;
use App\Models\CatalogItem;
use App\Models\Manufacturer;
use App\Support\Kunci;

/**
 * Mencocokkan (kategori, tipe, pabrikan, model, spesifikasi) dari CSV dengan jenis katalog, tanpa beda huruf dan spasi.
 *
 * match() hanya membaca. Yang akan dibuat hanya jenis yang sudah di-claim().
 */
class AssetKinds
{
    /** @var array<int, array<string, AssetType>> */
    private array $types = [];

    /** @var array<string, Manufacturer> */
    private array $manufacturers = [];

    /** @var array<string, CatalogItem> */
    private array $items = [];

    /** @var array<string, array<string, mixed>> */
    private array $kinds = [];

    /** @var array<string, true> */
    private array $claimed = [];

    /** @var array<string, int> */
    private array $ids = [];

    /** @param  array<string, list<array<string, mixed>>>  $categories  [nama => baris kategori] */
    public function __construct(private array $categories)
    {
        foreach (AssetType::query()->orderBy('id')->get() as $type) {
            $this->types[$type->category_id][$type->name_key] = $type;
        }

        // Nama ganda dari data lama: yang pertama dibuat.
        foreach (Manufacturer::query()->orderBy('id')->get() as $manufacturer) {
            $this->manufacturers[Kunci::dari($manufacturer->name)] ??= $manufacturer;
        }

        $this->items = CatalogItem::query()->whereNotNull('identity_key')->get()->keyBy('identity_key')->all();
    }

    /**
     * @param  array<string, string>  $values
     * @return array{key: string, id: ?int, name: string, unidentified: bool, borrowable: bool, error: ?string}
     */
    public function match(array $values): array
    {
        $keys = array_map(Kunci::dari(...), [
            'type' => $values['tipe'], 'manufacturer' => $values['manufacturer'], 'model' => $values['model'], 'specification' => $values['specification'],
        ]);
        $key = json_encode([$values['category'], ...array_values($keys)], JSON_THROW_ON_ERROR);

        if (! isset($this->kinds[$key])) {
            $categoryId = $this->categories[$values['category']][0]['id'] ?? null;
            $type = $categoryId === null ? null : ($this->types[$categoryId][$keys['type']] ?? null);
            $manufacturer = $this->manufacturers[$keys['manufacturer']] ?? null;
            // Tipe atau pabrikan yang belum ada berarti jenisnya pasti belum ada.
            $item = $type === null || ($keys['manufacturer'] !== '' && $manufacturer === null)
                ? null
                : ($this->items[CatalogItem::identityKey($type->id, $manufacturer?->id, $values['model'], $values['specification'])] ?? null);

            // Dalam satu berkas, ejaan pertama yang dipakai.
            $typeName = $type->name ?? $this->firstSpelling('type', fn (array $kind): bool => $kind['category'] === $values['category'] && $kind['type_key'] === $keys['type']) ?? $values['tipe'];
            $manufacturerName = $manufacturer->name ?? $this->firstSpelling('manufacturer', fn (array $kind): bool => $kind['manufacturer_key'] === $keys['manufacturer']) ?? $values['manufacturer'];
            $technical = $type->is_technical ?? AssetType::technicalByName($values['tipe']);

            $this->kinds[$key] = [
                'key' => $key,
                'id' => $item?->id,
                'name' => $item->name ?? CatalogItem::derivedName($typeName, $values['model'], $manufacturerName),
                'unidentified' => $technical && $keys['manufacturer'] === '' && $keys['model'] === '',
                'borrowable' => $item->is_borrowable ?? false,
                'error' => match (true) {
                    $item?->is_consumable === true => 'jenis ini sudah tercatat sebagai barang habis pakai',
                    $item?->is_active === false => 'jenis ini sudah diarsipkan',
                    default => null,
                },
                'category' => $values['category'],
                'type' => $typeName,
                'type_key' => $keys['type'],
                'type_exists' => $type !== null,
                'manufacturer' => $manufacturerName,
                'manufacturer_key' => $keys['manufacturer'],
                'manufacturer_exists' => $manufacturer !== null,
                'model' => $values['model'],
                'specification' => $values['specification'],
            ];
        }

        return $this->kinds[$key];
    }

    public function claim(string $key): void
    {
        $this->claimed[$key] = true;
    }

    /** @return list<string> kategori yang belum ada */
    public function newCategories(): array
    {
        return $this->unique(fn (array $kind): ?string => isset($this->categories[$kind['category']]) ? null : $kind['category']);
    }

    /** @return list<string> "Kategori > Tipe" */
    public function newTypes(): array
    {
        return $this->unique(fn (array $kind): ?string => $kind['type_exists'] ? null : "{$kind['category']} > {$kind['type']}"
            .(AssetType::technicalByName($kind['type']) ? '' : ' (nonteknis)'));
    }

    /** @return list<string> */
    public function newManufacturers(): array
    {
        return $this->unique(fn (array $kind): ?string => $kind['manufacturer_exists'] || $kind['manufacturer'] === '' ? null : $kind['manufacturer']);
    }

    /** @return list<string> */
    public function newItems(): array
    {
        return $this->unique(fn (array $kind): ?string => $kind['id'] === null ? $kind['key'] : null);
    }

    /** @return list<string> */
    public function warnings(): array
    {
        $models = $this->unique(fn (array $kind): ?string => Manufacturer::looksLikeModel($kind['manufacturer']) ? $kind['manufacturer'] : null);
        $twins = Manufacturer::query()->whereNull('name_key')->orderBy('id')->get()
            ->map(fn (Manufacturer $twin): string => "Pabrikan ganda di data master: {$twin->name} sama dengan {$this->manufacturers[Kunci::dari($twin->name)]->name}.");

        return [
            ...array_map(fn (string $name): string => "Pabrikan \"{$name}\" tampak memuat kode model. Isi hanya merek, pindahkan sisanya ke kolom model.", $models),
            ...$twins,
        ];
    }

    /**
     * Membuat tipe, pabrikan, dan jenis katalog bila belum ada.
     *
     * @param  array<string, mixed>  $attributes  hanya untuk jenis baru
     */
    public function ensure(string $key, int $categoryId, array $attributes = []): int
    {
        $kind = $this->kinds[$key];

        if ($kind['id'] !== null) {
            return $kind['id'];
        }

        if (! isset($this->ids[$key])) {
            $type = $this->types[$categoryId][$kind['type_key']] ??= AssetType::create(['category_id' => $categoryId, 'name' => $kind['type']]);
            $manufacturer = $kind['manufacturer_key'] === ''
                ? null
                : ($this->manufacturers[$kind['manufacturer_key']] ??= Manufacturer::create(['name' => $kind['manufacturer']]));

            $this->ids[$key] = CatalogItem::create([
                'type_id' => $type->id,
                'manufacturer_id' => $manufacturer?->id,
                'model' => $kind['model'],
                'specification' => $kind['specification'] === '' ? null : $kind['specification'],
                ...$attributes,
            ])->id;
        }

        return $this->ids[$key];
    }

    /** Jenis katalog yang benar-benar dibuat ensure(). */
    public function createdItems(): int
    {
        return count($this->ids);
    }

    private function firstSpelling(string $column, callable $matches): ?string
    {
        foreach ($this->kinds as $kind) {
            if ($matches($kind)) {
                return $kind[$column];
            }
        }

        return null;
    }

    /** @return list<string> */
    private function unique(callable $value): array
    {
        $found = [];

        foreach (array_keys($this->claimed) as $key) {
            $one = $value($this->kinds[$key]);

            if ($one !== null) {
                $found[$one] = $one;
            }
        }

        return array_values($found);
    }
}
