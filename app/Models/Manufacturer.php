<?php

namespace App\Models;

use App\Exceptions\WorkflowException;
use App\Support\Kunci;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Manufacturer extends Model
{
    use HasFactory;

    public const DUPLICATE = 'Pabrikan ini sudah ada dengan penulisan lain';

    protected $fillable = ['name'];

    protected static function booted(): void
    {
        static::saving(function (Manufacturer $manufacturer): void {
            if (! $manufacturer->isDirty('name')) {
                return;
            }

            if ($twin = self::sameName($manufacturer->name, $manufacturer->id)) {
                throw new WorkflowException(self::DUPLICATE.": {$twin->name}.");
            }

            $manufacturer->name_key = Kunci::dari($manufacturer->name);
        });

        static::updated(function (Manufacturer $manufacturer): void {
            if ($manufacturer->wasChanged('name')) {
                CatalogItem::refreshDerived($manufacturer->catalogItems()->getQuery());
            }
        });
    }

    /** Pabrikan bernama sama tanpa beda huruf dan spasi. Ganda dari data lama: yang pertama dibuat. */
    public static function sameName(string $name, ?int $exceptId = null): ?self
    {
        return self::query()->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))->orderBy('id')->get()
            ->first(fn (self $manufacturer): bool => Kunci::dari($manufacturer->name) === Kunci::dari($name));
    }

    public static function resolve(string $name): self
    {
        return self::sameName($name) ?? self::create(['name' => $name]);
    }

    /**
     * Isinya tampak memuat kode model, misalnya "ACER ONE 14.Z1402-3563" atau "EAP110". Hanya untuk peringatan.
     * Merek berangka seperti 3M dan 3Com tidak terkena.
     */
    public static function looksLikeModel(string $name): bool
    {
        [$first, $rest] = [...explode(' ', Kunci::dari($name), 2), ''];

        return preg_match('/[0-9]/', $rest) === 1 || preg_match_all('/[0-9]/', $first) >= 2;
    }

    public function catalogItems(): HasMany
    {
        return $this->hasMany(CatalogItem::class);
    }
}
