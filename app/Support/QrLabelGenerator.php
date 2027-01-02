<?php

namespace App\Support;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use InvalidArgumentException;

/**
 * Generator QR SVG inline ringan tanpa Imagick.
 * Isi QR selalu string inventory_number mentah (bukan URL) agar kompatibel dengan kamera HP dan USB 2D Barcode Scanner.
 */
class QrLabelGenerator
{
    public function svg(string $inventoryNumber): string
    {
        $kode = trim($inventoryNumber);

        if ($kode === '') {
            throw new InvalidArgumentException('Nomor inventaris tidak boleh kosong.');
        }

        $options = new QROptions([
            'outputType' => QROutputInterface::MARKUP_SVG,
            'outputBase64' => false,
            'eccLevel' => EccLevel::M,
            'addQuietzone' => true,
            'quietzoneSize' => 2,
            'drawLightModules' => false,
            'svgAddXmlHeader' => false,
            'svgUseFillAttributes' => true,
        ]);

        return (new QRCode($options))->render($kode);
    }
}
