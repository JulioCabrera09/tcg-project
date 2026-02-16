<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Printing;
use Illuminate\Support\Facades\DB;
use Jenssegers\ImageHash\ImageHash;
use Jenssegers\ImageHash\Implementations\PerceptualHash;
use Intervention\Image\Facades\Image;

class BuildPrintingArtworkHashes extends Command
{
    protected $signature = 'ygo:build-printing-artwork-hashes {--only-missing}';
    protected $description = 'Build perceptual hashes for artwork (cropped) images per printing';

    public function handle()
    {
        $this->info('⏳ Building artwork hashes for printings...');

        $hasher = new ImageHash(new PerceptualHash());

        $query = Printing::query()
            ->where('game', 'ygo')
            ->whereNotNull('image_url');

        if ($this->option('only-missing')) {
            $query->whereDoesntHave('imageHash', function ($q) {
                $q->whereNotNull('phash_art');
            });
        }

        $total = $query->count();
        $this->info("Printings a procesar: {$total}");

        $bar = $this->output->createProgressBar($total);
        $bar->start();

        $query->chunkById(200, function ($printings) use ($hasher, $bar) {
            foreach ($printings as $printing) {
                try {
                    $path = $this->localImagePath($printing->image_url);
                    if (!$path || !file_exists($path)) {
                        $bar->advance();
                        continue;
                    }

                    // Cargar imagen
                    $img = Image::make($path);

                    // Recorte aproximado del artwork (zona central)
                    $w = $img->width();
                    $h = $img->height();

                    $cropW = (int) ($w * 0.72);
                    $cropH = (int) ($h * 0.55);
                    $x = (int) (($w - $cropW) / 2);
                    $y = (int) ($h * 0.12);

                    $img->crop($cropW, $cropH, $x, $y);

                    // Guardar temporal
                    $tmp = sys_get_temp_dir() . '/art_' . uniqid() . '.jpg';
                    $img->save($tmp, 85, 'jpg');

                    // Hash
                    $hash = $hasher->hash($tmp)->toHex();

                    unlink($tmp);

                    // Buckets
                    $bucket1 = substr($hash, 0, 1);
                    $bucket2 = substr($hash, 0, 2);

                    DB::table('printing_image_hashes')->updateOrInsert(
                        [
                            'printing_id' => $printing->id,
                            'game' => 'ygo',
                        ],
                        [
                            'phash_art' => $hash,
                            'bucket1_art' => $bucket1,
                            'bucket2_art' => $bucket2,
                            'updated_at' => now(),
                        ]
                    );

                } catch (\Throwable $e) {
                }

                $bar->advance();
            }
        });

        $bar->finish();
        $this->newLine();
        $this->info('✅ Artwork hashes generados');
    }


    // Convierte image_url en path local

    private function localImagePath(?string $url): ?string
    {
        if (!$url) return null;

        // Caso 1: image_url ya es un filename
        $filename = basename($url);

        $path = storage_path('tcg-cards/storage/app/tcg-images/' . $filename);

        return file_exists($path) ? $path : null;
    }

}
