<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Foto barang (bukan data pribadi). Dengan catalog_item_id = foto templat model. */
class Photo extends Model
{
    protected $fillable = ['disk', 'path', 'caption', 'catalog_item_id', 'uploaded_by'];

    public function catalogItem(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class);
    }

    public function assets(): HasMany
    {
        return $this->hasMany(Asset::class);
    }

    /** Mengikuti alamat yang sedang dibuka, bukan APP_URL, karena server bisa diakses lewat beberapa IP. */
    public function url(): string
    {
        return asset('storage/'.$this->path);
    }
}
