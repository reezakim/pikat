<?php

namespace App\Models;

use App\Support\CsvBerkas;
use App\Support\Kunci;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Tipe barang di bawah kategori, misalnya Access Point. Unik per kategori tanpa beda huruf besar/kecil. */
class AssetType extends Model
{
    /**
     * Nilai awal is_technical saat tipe dibuat, termasuk yang diawali kata ini ("Meja Komputer").
     * Setelah itu kolom is_technical yang menentukan.
     */
    public const NON_TECHNICAL = ['kursi', 'meja', 'rak', 'lemari', 'papan tulis'];

    protected $fillable = ['category_id', 'name', 'is_technical'];

    protected static function booted(): void
    {
        static::saving(function (AssetType $type): void {
            if ($type->isDirty('name')) {
                $type->name = CsvBerkas::rapikan($type->name);
                $type->name_key = Kunci::dari($type->name);
            }

            $type->is_technical ??= self::technicalByName($type->name);
        });

        static::updated(function (AssetType $type): void {
            if ($type->wasChanged(['name', 'category_id'])) {
                CatalogItem::refreshDerived($type->catalogItems()->getQuery());
            }
        });
    }

    protected function casts(): array
    {
        return ['is_technical' => 'boolean'];
    }

    public static function technicalByName(string $name): bool
    {
        $key = Kunci::dari($name);

        foreach (self::NON_TECHNICAL as $word) {
            if ($key === $word || str_starts_with($key, $word.' ')) {
                return false;
            }
        }

        return true;
    }

    /** Tipe di kategori itu tanpa beda huruf dan spasi, dibuat bila belum ada. */
    public static function resolve(int $categoryId, string $name): self
    {
        return self::query()->where('category_id', $categoryId)->where('name_key', Kunci::dari($name))->first()
            ?? self::create(['category_id' => $categoryId, 'name' => $name]);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function catalogItems(): HasMany
    {
        return $this->hasMany(CatalogItem::class, 'type_id');
    }
}
