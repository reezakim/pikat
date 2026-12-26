<?php

namespace App\Filament\Admin\Filters;

use App\Models\AssetType;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Manufacturer;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Illuminate\Database\Eloquent\Builder;

/** Filter Kategori > Tipe > Pabrikan > Model, dipakai menu Aset dan Katalog. */
class KindFilters
{
    private const LABELS = ['kategori' => 'Kategori', 'tipe' => 'Tipe', 'pabrikan' => 'Pabrikan', 'model' => 'Model'];

    public static function katalog(): Filter
    {
        return self::buat(fn (Builder $query, Closure $saring) => $saring($query));
    }

    public static function aset(): Filter
    {
        return self::buat(fn (Builder $query, Closure $saring) => $query->whereHas('catalogItem', $saring));
    }

    /**
     * Kebalikan dari Kategori dan Tipe, dan boleh lebih dari satu. Dipakai sebelum aksi massal,
     * misal semua aset satu ruang selain lemari dan mejanya.
     */
    public static function kecuali(): Filter
    {
        $daftar = fn (mixed $nilai): array => array_values(array_filter(array_map(self::angka(...), is_array($nilai) ? $nilai : [])));

        return Filter::make('kecuali')
            ->schema([
                Select::make('kategori')->label('Kecuali kategori')->multiple()->searchable()
                    ->options(fn (): array => Category::query()->orderBy('name')->pluck('name', 'id')->all()),
                Select::make('tipe')->label('Kecuali tipe')->multiple()->searchable()
                    ->options(fn (): array => self::tipe(null)),
            ])
            ->query(function (Builder $query, array $data) use ($daftar): void {
                foreach (['category_id' => $daftar($data['kategori'] ?? null), 'type_id' => $daftar($data['tipe'] ?? null)] as $kolom => $ids) {
                    if ($ids !== []) {
                        // Jenis yang belum bertipe tetap ikut tampil.
                        $query->whereDoesntHave('catalogItem', fn (Builder $item) => $item->whereIn("catalog_items.{$kolom}", $ids));
                    }
                }
            })
            ->indicateUsing(fn (array $data): array => array_values(array_filter([
                ($nama = Category::query()->whereKey($daftar($data['kategori'] ?? null))->orderBy('name')->pluck('name'))->isEmpty()
                    ? null : Indicator::make("Kecuali kategori: {$nama->implode(', ')}")->removeField('kategori'),
                ($nama = AssetType::query()->whereKey($daftar($data['tipe'] ?? null))->orderBy('name')->pluck('name'))->isEmpty()
                    ? null : Indicator::make("Kecuali tipe: {$nama->implode(', ')}")->removeField('tipe'),
            ])));
    }

    private static function buat(Closure $terapkan): Filter
    {
        return Filter::make('jenis')
            ->schema([
                Select::make('kategori')->label('Kategori')->searchable()->live()
                    ->options(fn (): array => Category::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->afterStateUpdated(fn (Set $set) => [$set('tipe', null), $set('model', null)]),
                Select::make('tipe')->label('Tipe')->searchable()->live()
                    ->options(fn (Get $get): array => self::tipe(self::angka($get('kategori'))))
                    ->afterStateUpdated(fn (Set $set) => $set('model', null)),
                Select::make('pabrikan')->label('Pabrikan')->searchable()
                    ->options(fn (): array => Manufacturer::query()->orderBy('name')->pluck('name', 'id')->all()),
                Select::make('model')->label('Model')->searchable()
                    ->options(fn (Get $get): array => self::model(self::angka($get('kategori')), self::angka($get('tipe')))),
            ])
            ->query(function (Builder $query, array $data) use ($terapkan): void {
                $saring = self::saring($data);

                if ($saring !== null) {
                    $terapkan($query, $saring);
                }
            })
            ->indicateUsing(fn (array $data): array => self::indikator($data));
    }

    /** @return array<int, string> */
    private static function tipe(?int $kategori): array
    {
        return AssetType::query()->with('category')->when($kategori !== null, fn (Builder $query) => $query->where('category_id', $kategori))
            ->orderBy('name')->orderBy('id')->get()
            // Tipe bernama sama boleh ada di beberapa kategori.
            ->mapWithKeys(fn (AssetType $type): array => [$type->id => $kategori === null ? "{$type->name} ({$type->category->name})" : $type->name])->all();
    }

    /** @return array<string, string> */
    private static function model(?int $kategori, ?int $tipe): array
    {
        return CatalogItem::query()->toBase()->whereNotNull('model')
            ->when($kategori !== null, fn ($query) => $query->where('category_id', $kategori))
            ->when($tipe !== null, fn ($query) => $query->where('type_id', $tipe))
            ->groupByRaw('lower(model)')->orderByRaw('lower(model)')
            ->selectRaw('lower(model) AS kunci, min(model) AS nama')->pluck('nama', 'kunci')->all();
    }

    /** @param  array<string, mixed>  $data */
    private static function saring(array $data): ?Closure
    {
        $kolom = array_filter([
            'category_id' => self::angka($data['kategori'] ?? null),
            'type_id' => self::angka($data['tipe'] ?? null),
            'manufacturer_id' => self::angka($data['pabrikan'] ?? null),
        ], fn (?int $id): bool => $id !== null);
        $model = self::teks($data['model'] ?? null);

        return $kolom === [] && $model === null ? null : function (Builder $query) use ($kolom, $model): void {
            foreach ($kolom as $nama => $id) {
                $query->where("catalog_items.{$nama}", $id);
            }

            if ($model !== null) {
                $query->whereRaw('lower(catalog_items.model) = lower(?)', [$model]);
            }
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<Indicator>
     */
    private static function indikator(array $data): array
    {
        if (self::saring($data) === null) {
            return [];
        }

        $nilai = [
            'kategori' => Category::query()->find(self::angka($data['kategori'] ?? null))?->name,
            'tipe' => AssetType::query()->find(self::angka($data['tipe'] ?? null))?->name,
            'pabrikan' => Manufacturer::query()->find(self::angka($data['pabrikan'] ?? null))?->name,
            'model' => self::teks($data['model'] ?? null),
        ];
        $indikator = [];

        foreach (array_filter($nilai) as $nama => $teks) {
            $indikator[] = Indicator::make(self::LABELS[$nama].": {$teks}")->removeField($nama);
        }

        return $indikator;
    }

    private static function angka(mixed $nilai): ?int
    {
        return is_scalar($nilai) && ctype_digit((string) $nilai) ? (int) $nilai : null;
    }

    private static function teks(mixed $nilai): ?string
    {
        return is_scalar($nilai) && filled($nilai) ? (string) $nilai : null;
    }
}
