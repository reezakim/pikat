<?php

namespace App\Filament\Support;

use Filament\Forms\Components\FileUpload;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/** Isian foto profil. Berkas tidak disimpan Filament, melainkan diolah ulang oleh AccountManager. */
class FotoProfil
{
    public static function isian(): FileUpload
    {
        return FileUpload::make('avatar')->label('Foto profil')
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
            ->helperText('JPG, PNG, atau WebP, maksimal 5 MB. Kosongkan bila tidak diganti.');
    }

    /** Berkas sementara masih memuat metadata asli, jadi jangan menunggu pembersihan otomatis. */
    public static function buangSementara(mixed $file): void
    {
        if ($file instanceof TemporaryUploadedFile) {
            $file->delete();
        }
    }
}
