<?php

namespace App\Services;

use App\Exceptions\WorkflowException;
use finfo;
use GdImage;
use Illuminate\Http\UploadedFile;

/**
 * Mengolah ulang gambar unggahan menjadi JPEG baru.
 *
 * Menyimpan ulang membuang metadata (termasuk GPS) dan menetralkan berkas yang disamarkan.
 */
class ImageProcessor
{
    private const MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    private const MAX_BYTES = 5 * 1024 * 1024;

    /** Menahan gambar yang kecil di disk tetapi sangat besar di memori. Butuh memory_limit 256M. */
    private const MAX_PIXELS = 40_000_000;

    private const QUALITY = 85;

    /** @return string isi berkas JPEG */
    public function toJpeg(UploadedFile $file, int $maxSide): string
    {
        $contents = $file->isValid() ? $file->get() : false;

        if (! is_string($contents) || $contents === '') {
            throw new WorkflowException('Berkas foto gagal diunggah. Coba lagi.');
        }

        if (strlen($contents) > self::MAX_BYTES) {
            throw new WorkflowException('Ukuran foto maksimal 5 MB.');
        }

        // Dari isi berkas. Ekstensi dan tipe kiriman browser tidak dipercaya.
        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($contents);

        if (! in_array($mime, self::MIMES, true)) {
            throw new WorkflowException('Berkas bukan foto. Gunakan JPG, PNG, atau WebP.');
        }

        $size = @getimagesizefromstring($contents);

        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            throw new WorkflowException('Foto tidak bisa dibaca. Coba foto lain.');
        }

        if ($size[0] * $size[1] > self::MAX_PIXELS) {
            throw new WorkflowException('Resolusi foto terlalu besar. Perkecil dulu, lalu unggah lagi.');
        }

        $source = @imagecreatefromstring($contents);

        if ($source === false) {
            throw new WorkflowException('Foto tidak bisa dibaca. Coba foto lain.');
        }

        // Diperkecil sebelum diputar, supaya memori tidak menampung dua gambar besar.
        $image = $this->orient($this->shrink($source, $maxSide), $mime === 'image/jpeg' ? $this->orientation($contents) : 1);

        ob_start();
        $written = imagejpeg($image, null, self::QUALITY);
        $jpeg = (string) ob_get_clean();

        if (! $written || $jpeg === '') {
            throw new WorkflowException('Foto gagal diolah. Coba foto lain.');
        }

        return $jpeg;
    }

    private function shrink(GdImage $source, int $maxSide): GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, $maxSide / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $target = imagecreatetruecolor($newWidth, $newHeight);
        // JPEG tidak mengenal transparan, jadi latarnya putih.
        imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        return $target;
    }

    private function orientation(string $contents): int
    {
        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, $contents);
        rewind($stream);
        $exif = @exif_read_data($stream);
        fclose($stream);

        return is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
    }

    /** imagerotate memutar berlawanan arah jarum jam. */
    private function orient(GdImage $image, int $orientation): GdImage
    {
        $angle = match ($orientation) {
            3, 4 => 180,
            5, 6 => -90,
            7, 8 => 90,
            default => 0,
        };

        if ($angle !== 0) {
            $image = imagerotate($image, $angle, 0);
        }

        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        return $image;
    }
}
