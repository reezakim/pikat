<?php

namespace App\Filament\Support;

use App\Models\CatalogItem;
use App\Models\Photo;
use App\Support\Ringkas;
use Filament\Forms\Components\FileUpload;
use Illuminate\Support\HtmlString;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/** Foto model dan aset: gambar yang tampil, isian unggah, dan pilihan bergambar. */
class FotoBarang
{
    /** Alamat foto, atau siluet alatnya bila belum ada foto. $barang: jenisnya, atau nama kelompok bila kartunya berisi banyak jenis. */
    public static function url(?Photo $photo, CatalogItem|string $barang): string
    {
        return $photo?->url() ?? SiluetAlat::url($barang instanceof CatalogItem ? Ringkas::tipe($barang) : $barang);
    }

    public static function isian(string $name, string $label): FileUpload
    {
        return FileUpload::make($name)->label($label)
            ->image()
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
            ->maxSize(5120)
            ->automaticallyResizeImagesMode('contain')
            ->automaticallyResizeImagesToWidth('1600')
            ->automaticallyResizeImagesToHeight('1600')
            ->automaticallyUpscaleImagesWhenResizing(false)
            ->storeFiles(false)
            ->validationMessages([
                'mimetypes' => 'Berkas bukan foto. Gunakan JPG, PNG, atau WebP.',
                'max' => 'Ukuran foto maksimal 5 MB.',
            ])
            ->helperText('JPG, PNG, atau WebP, maksimal 5 MB.');
    }

    /** Label pilihan radio dengan gambar kecil. */
    public static function label(Photo $photo, string $text): HtmlString
    {
        return new HtmlString('<span class="pikat-pilihan-foto"><img src="'.e($photo->url()).'" alt="" loading="lazy"><span>'.e($text).'</span></span>');
    }

    /** Membuang unggahan sementara yang masih memuat metadata asli. */
    public static function buangSementara(mixed $files): void
    {
        foreach (is_array($files) ? $files : [$files] as $file) {
            if ($file instanceof TemporaryUploadedFile) {
                $file->delete();
            }
        }
    }
}
