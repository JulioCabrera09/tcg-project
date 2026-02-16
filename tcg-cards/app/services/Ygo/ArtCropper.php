<?php

namespace App\Services\Ygo;

use Imagick;
use ImagickException;

class ArtCropper
{

    // Versión del crop (para compatibilidad futura)

    public const VERSION = 'v1';


    // Recorta el arte principal de una carta YGO

    public function cropArt(string $imagePath): Imagick
    {
        if (!file_exists($imagePath)) {
            throw new \RuntimeException("Imagen no encontrada: {$imagePath}");
        }

        try {
            $image = new Imagick($imagePath);
            $image->setImageColorspace(Imagick::COLORSPACE_RGB);

            $width  = $image->getImageWidth();
            $height = $image->getImageHeight();


            // Coordenadas del arte YGO (V1)
            // Ajustadas para cartas estándar

            $cropX = (int) round($width  * 0.08);
            $cropY = (int) round($height * 0.15);

            $cropWidth  = (int) round($width  * 0.84);
            $cropHeight = (int) round($height * 0.52);

            $image->cropImage(
                $cropWidth,
                $cropHeight,
                $cropX,
                $cropY
            );

            // Normalizar tamaño (clave para hashing consistente)
            $image->resizeImage(512, 512, Imagick::FILTER_LANCZOS, 1);

            // Reset canvas
            $image->setImagePage(0, 0, 0, 0);

            return $image;

        } catch (ImagickException $e) {
            throw new \RuntimeException(
                'Error procesando imagen: ' . $e->getMessage()
            );
        }
    }
}
