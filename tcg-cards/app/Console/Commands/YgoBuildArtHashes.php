<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Printing;
use App\Models\PrintingImageHash;
use Jenssegers\ImageHash\ImageHash;
use Jenssegers\ImageHash\Implementations\PerceptualHash;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;

class YgoBuildArtHashes extends Command
{
    protected $signature = 'ygo:build-art-hashes
        {--limit=0 : Limitar cantidad total}
        {--chunk=50 : Tamaño de chunk}
        {--only-missing : Solo generar hashes faltantes}';

    protected $description = 'Genera phash_art recortando solo el arte de cartas YGO';

    public function handle(): int
    {
        // Image manager
        $manager = new ImageManager(new Driver());

        // Perceptual hash
        $hasher = new ImageHash(new PerceptualHash());

        $limit       = (int) $this->option('limit');
        $chunk       = max(10, (int) $this->option('chunk'));
        $onlyMissing = (bool) $this->option('only-missing');

        $query = Printing::where('game', 'ygo');

        if ($onlyMissing) {
            $query->whereDoesntHave('imageHash', function ($q) {
                $q->whereNotNull('phash_art');
            });
        }

        if ($limit > 0) {
            $query->limit($limit);
        }

        $total = $query->count();
        $this->info("Procesando {$total} imágenes…");

        $processed = 0;
        $saved     = 0;

        $query->chunkById($chunk, function ($printings) use (
            $manager,
            $hasher,
            &$processed,
            &$saved
        ) {
            foreach ($printings as $printing) {
                $processed++;

                // Ruta REAL del archivo
                $path = storage_path("app/tcg-images/{$printing->id}.jpg");

                // Si no existe, se salta (NO es error)
                if (!file_exists($path)) {
                    continue;
                }

                // Archivo corrupto o incompleto
                if (filesize($path) < 1024) {
                    $this->warn("ID {$printing->id}: archivo demasiado pequeño");
                    continue;
                }

                // Validar MIME real
                $mime = mime_content_type($path);
                if (!$mime || !str_starts_with($mime, 'image/')) {
                    $this->warn("ID {$printing->id}: MIME inválido ({$mime})");
                    continue;
                }

                try {
                    $img = $manager->read($path);

                    // Recorte aproximado del arte YGO
                    $img->crop(
                        (int) ($img->width()  * 0.80),
                        (int) ($img->height() * 0.45),
                        (int) ($img->width()  * 0.10),
                        (int) ($img->height() * 0.12)
                    );

                    $hash = $hasher->hash($img)->toHex();

                    PrintingImageHash::updateOrCreate(
                        [
                            'printing_id' => $printing->id,
                            'game'        => 'ygo',
                            'algorithm'   => 'phash_art_v1',
                        ],
                        [
                            // columna legacy obligatoria
                            'phash'       => $hash,

                            // nuevo hash de arte
                            'phash_art'   => $hash,

                            'bucket1_art' => substr($hash, 0, 1),
                            'bucket2_art' => substr($hash, 0, 2),
                        ]
                    );


                    $saved++;
                } catch (\Throwable $e) {
                    $this->error("Error ID {$printing->id}: {$e->getMessage()}");
                }
            }
        });

        $this->info("Proceso terminado. Guardados: {$saved} / Procesados: {$processed}");

        return self::SUCCESS;
    }
}
