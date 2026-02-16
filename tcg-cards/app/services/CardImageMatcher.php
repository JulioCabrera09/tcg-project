<?php

namespace App\Services;

use App\Models\CardPrinting;
use Illuminate\Support\Collection;
use Imagick;
use ImagickException;

class CardImageMatcher
{

    // Normaliza una imagen para hashing y OpenCV

    protected function normalizeImage(string $imagePath): Imagick
    {
        $img = new Imagick($imagePath);

        // Quitar metadata (EXIF, perfiles, etc.)
        $img->stripImage();

        // Tamaño estándar (mantiene proporción)
        $img->resizeImage(512, 512, Imagick::FILTER_LANCZOS, 1, true);

        // Escala de grises
        $img->setImageColorspace(Imagick::COLORSPACE_GRAY);

        // Mejora contraste (MUY importante para cartas)
        $img->normalizeImage();
        $img->contrastImage(true);

        // Reduce ruido ligero
        $img->blurImage(1, 0.5);

        return $img;
    }


    // Genera un dHash (64 bits)

    public function generateHash(string $imagePath): string
    {
        $img = $this->normalizeImage($imagePath);

        // dHash requiere 9x8
        $img->resizeImage(9, 8, Imagick::FILTER_LANCZOS, 1);

        $pixels = $img->exportImagePixels(
            0,
            0,
            9,
            8,
            "I",
            Imagick::PIXEL_CHAR
        );

        $hash = '';

        for ($y = 0; $y < 8; $y++) {
            for ($x = 0; $x < 8; $x++) {
                $left  = $pixels[$y * 9 + $x];
                $right = $pixels[$y * 9 + $x + 1];
                $hash .= ($left > $right) ? '1' : '0';
            }
        }

        return $hash;
    }


    // Distancia de Hamming entre dos hashes

    public function hammingDistance(string $a, string $b): int
    {
        if (strlen($a) !== strlen($b)) {
            return PHP_INT_MAX;
        }

        return substr_count($a ^ $b, '1');
    }

    // Busca coincidencias por hash

    public function findMatches(string $hash, int $maxDistance = 12): Collection
    {
        return CardPrinting::query()
            ->whereNotNull('image_hash')
            ->get()
            ->map(function ($printing) use ($hash) {
                $distance = $this->hammingDistance(
                    $hash,
                    $printing->image_hash
                );

                return [
                    'printing' => $printing,
                    'distance' => $distance,
                ];
            })
            ->filter(fn ($r) => $r['distance'] <= $maxDistance)
            ->sortBy('distance')
            ->values();
    }


    // (Preparación) Guarda imagen normalizada para OpenCV

    public function saveNormalizedForOpenCV(string $imagePath, string $outputPath): void
    {
        $img = $this->normalizeImage($imagePath);
        $img->writeImage($outputPath);
    }
}
