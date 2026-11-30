<?php

namespace App\Filament\Support;

use App\Models\Photo;
use Filament\Forms\Components\FileUpload;
use Illuminate\Support\HtmlString;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/** Foto model dan aset: gambar yang tampil, isian unggah, dan pilihan bergambar. */
class FotoBarang
{
    /** Alamat foto, atau ikon bawaan (Heroicons cube) bila belum ada foto. */
    public static function url(?Photo $photo): string
    {
        return $photo?->url() ?? 'data:image/svg+xml;base64,'.base64_encode(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="-12 -12 48 48"><rect x="-12" y="-12" width="48" height="48" fill="#F1F5F9"/>'
            .'<path fill="none" stroke="#475569" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" '
            .'d="m21 7.5-9-5.25L3 7.5m18 0-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9"/></svg>',
        );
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
