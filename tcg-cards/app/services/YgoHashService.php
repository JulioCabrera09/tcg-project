<?php

namespace App\Services;

use Jenssegers\ImageHash\ImageHash;
use Jenssegers\ImageHash\Implementations\PerceptualHash;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;

class YgoHashService
{
    protected ImageManager $manager;
    protected ImageHash $hasher;

    public function __construct()
    {
        $this->manager = new ImageManager(new Driver());
        $this->hasher  = new ImageHash(new PerceptualHash());
    }

    public function hashFromFile(string $path): string
    {
        $img = $this->manager->read($path);

        // MISMO recorte que usaste al generar hashes
        $img->crop(
            (int) ($img->width() * 0.8),
            (int) ($img->height() * 0.45),
            (int) ($img->width() * 0.1),
            (int) ($img->height() * 0.12)
        );

        return $this->hasher->hash($img)->toHex();
    }
}
