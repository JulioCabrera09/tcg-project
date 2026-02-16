<?php

namespace App\Console\Commands;

use App\Models\Printing;
use App\Models\PrintingImageHash;
use Illuminate\Console\Command;
use Jenssegers\ImageHash\ImageHash;
use Jenssegers\ImageHash\Implementations\PerceptualHash;

class YgoBuildArtworkHashesFromFiles extends Command
{
    protected $signature = 'ygo:build-artwork-hashes-from-files
        {--dir= : Carpeta donde están los .jpg (default storage/app/tcg-images)}
        {--chunk=500 : Tamaño de lote}
        {--only-missing : Solo calcula si phash_art está null}
        {--limit=0 : Limite (0 sin limite)}
        {--x=0.08 : X inicio (proporción) del recorte artwork}
        {--y=0.16 : Y inicio (proporción) del recorte artwork}
        {--w=0.84 : Ancho (proporción) del recorte artwork}
        {--h=0.46 : Alto (proporción) del recorte artwork}';

    protected $description = 'Genera pHash de ARTWORK (phash_art) leyendo imágenes ya descargadas (sin red)';

    public function handle(): int
    {
        $dir = (string)($this->option('dir') ?: storage_path('app/tcg-images'));
        $chunk = max(50, (int)$this->option('chunk'));
        $onlyMissing = (bool)$this->option('only-missing');
        $limit = max(0, (int)$this->option('limit'));

        // Recorte (proporciones)
        $rx = (float)$this->option('x');
        $ry = (float)$this->option('y');
        $rw = (float)$this->option('w');
        $rh = (float)$this->option('h');

        if (!is_dir($dir)) {
            $this->error("No existe carpeta: {$dir}");
            return self::FAILURE;
        }

        if (!extension_loaded('gd')) {
            $this->error("La extensión GD no está habilitada en PHP. Actívala para poder recortar imágenes.");
            return self::FAILURE;
        }

        $hasher = new ImageHash(new PerceptualHash());

        $q = Printing::query()
            ->where('game', 'ygo')
            ->orderBy('id');

        // Solo los que no tienen phash_art
        if ($onlyMissing) {
            $q->where(function ($qq) {
                $qq->whereHas('imageHash', function ($q2) {
                    $q2->whereNull('phash_art');
                })->orWhereDoesntHave('imageHash');
            });
        }


        if ($limit > 0) $q->limit($limit);

        $total = (clone $q)->count();
        $this->info("Printings a procesar: {$total} | dir={$dir}");
        $this->info("Recorte artwork: x={$rx}, y={$ry}, w={$rw}, h={$rh}");

        $bar = $this->output->createProgressBar($total);
        $bar->start();

        $processed = 0;
        $saved = 0;
        $failed = 0;

        $q->chunkById($chunk, function ($printings) use (
            $dir,
            $hasher,
            &$processed,
            &$saved,
            &$failed,
            $bar,
            $limit,
            $rx, $ry, $rw, $rh
        ) {
            $rows = [];

            foreach ($printings as $p) {
                if ($limit > 0 && $processed >= $limit) return false;

                $processed++;

                $file = $dir . DIRECTORY_SEPARATOR . $p->id . '.jpg';
                if (!is_file($file)) {
                    $failed++;
                    $bar->advance();
                    continue;
                }

                try {
                    // 1) Cargar imagen JPG
                    $im = @imagecreatefromjpeg($file);
                    if (!$im) {
                        $failed++;
                        $bar->advance();
                        continue;
                    }

                    $W = imagesx($im);
                    $H = imagesy($im);

                    // 2) Calcular rect del artwork por proporciones
                    $x = (int)round($W * $rx);
                    $y = (int)round($H * $ry);
                    $w = (int)round($W * $rw);
                    $h = (int)round($H * $rh);

                    // Asegurar límites válidos
                    $x = max(0, min($x, $W - 1));
                    $y = max(0, min($y, $H - 1));
                    $w = max(1, min($w, $W - $x));
                    $h = max(1, min($h, $H - $y));

                    // 3) Recortar
                    $crop = imagecrop($im, ['x' => $x, 'y' => $y, 'width' => $w, 'height' => $h]);
                    imagedestroy($im);

                    if (!$crop) {
                        $failed++;
                        $bar->advance();
                        continue;
                    }

                    // 4) Guardar recorte temporal
                    $tmp = tempnam(sys_get_temp_dir(), 'ygo_art_');
                    if ($tmp === false) {
                        imagedestroy($crop);
                        $failed++;
                        $bar->advance();
                        continue;
                    }

                    // Guardamos como JPG (calidad 90)
                    imagejpeg($crop, $tmp, 90);
                    imagedestroy($crop);

                    // 5) Hashear el recorte
                    $hash = $hasher->hash($tmp)->toHex();
                    @unlink($tmp);

                    if (strlen($hash) !== 16) {
                        $failed++;
                        $bar->advance();
                        continue;
                    }

                    $rows[] = [
                        'printing_id' => $p->id,
                        'game' => $p->game,

                        // Solo actualizamos las columnas de artwork
                        'phash_art' => $hash,
                        'bucket1_art' => substr($hash, 0, 1),
                        'bucket2_art' => substr($hash, 0, 2),

                        'image_file' => $file,

                        'computed_at' => now(),
                        'updated_at' => now(),
                        'created_at' => now(),
                    ];

                    $saved++;
                } catch (\Throwable $e) {
                    $failed++;
                }

                $bar->advance();
            }

            if ($rows) {
                PrintingImageHash::upsert(
                    $rows,
                    ['printing_id'],
                    ['game','phash_art','bucket1_art','bucket2_art','image_file','computed_at','updated_at']
                );
            }

            return true;
        });

        $bar->finish();
        $this->newLine(2);

        $this->info("Listo. Procesados: {$processed} | Guardados: {$saved} | Fallidos: {$failed}");
        return self::SUCCESS;
    }
}
