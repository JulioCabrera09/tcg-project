<?php

namespace App\Console\Commands;

use App\Models\Printing;
use App\Models\PrintingImageHash;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Jenssegers\ImageHash\ImageHash;
use Jenssegers\ImageHash\Implementations\PerceptualHash;

class YgoBuildHashesFromFiles extends Command
{
    protected $signature = 'ygo:build-hashes-from-files
        {--dir= : Carpeta donde están las imágenes (default storage/app/tcg-images)}
        {--chunk=500 : Tamaño de lote}
        {--only-missing : Solo crea si no existe hash}
        {--limit=0 : Limite (0 sin limite)}
        {--exts=jpg,jpeg,png,webp : Extensiones permitidas (sin punto)}
        {--log-errors : Muestra y guarda detalle del error}
        {--dry-run : No escribe en DB, solo simula}';

    protected $description = 'Genera pHash leyendo imágenes ya descargadas (sin red)';

    public function handle(): int
    {
        $dir = (string)($this->option('dir') ?: storage_path('app/tcg-images'));
        $chunk = max(50, (int)$this->option('chunk'));
        $onlyMissing = (bool)$this->option('only-missing');
        $limit = max(0, (int)$this->option('limit'));
        $logErrors = (bool)$this->option('log-errors');
        $dryRun = (bool)$this->option('dry-run');

        $exts = array_values(array_filter(array_map(
            fn ($e) => strtolower(trim((string)$e)),
            explode(',', (string)$this->option('exts'))
        )));

        if (!$exts) {
            $exts = ['jpg', 'jpeg', 'png', 'webp'];
        }

        if (!is_dir($dir)) {
            $this->error("No existe carpeta: {$dir}");
            return self::FAILURE;
        }

        $hasher = new ImageHash(new PerceptualHash());

        $q = Printing::query()
            ->where('game', 'ygo')
            ->orderBy('id');

        if ($onlyMissing) {
            $q->whereDoesntHave('imageHash');
        }

        if ($limit > 0) {
            $q->limit($limit);
        }

        $total = (clone $q)->count();
        $this->info("Printings a procesar: {$total} | dir={$dir} | exts=" . implode(',', $exts) . ($dryRun ? " | DRY-RUN" : ""));

        $bar = $this->output->createProgressBar($total);
        $bar->start();

        $processed = 0;
        $saved = 0;
        $failed = 0;
        $missing = 0;

        $q->chunkById($chunk, function ($printings) use (
            $dir, $hasher, $exts, &$processed, &$saved, &$failed, &$missing, $bar, $limit, $logErrors, $dryRun
        ) {
            $rows = [];

            foreach ($printings as $p) {
                if ($limit > 0 && $processed >= $limit) {
                    return false;
                }

                $processed++;

                $file = $this->findFileById($dir, (string)$p->id, $exts);

                if (!$file) {
                    $missing++;
                    $failed++;
                    $bar->advance();
                    continue;
                }

                try {
                    $hash = $hasher->hash($file)->toHex();

                    // En perceptual hash de 64-bit normalmente es 16 hex chars.
                    if (strlen($hash) !== 16) {
                        $failed++;
                        if ($logErrors) {
                            $msg = "Hash inválido len=" . strlen($hash) . " printing_id={$p->id} file={$file}";
                            $this->warn($msg);
                            Log::warning($msg);
                        }
                        $bar->advance();
                        continue;
                    }

                    $rows[] = [
                        'printing_id' => $p->id,
                        'game' => 'ygo',
                        'phash' => $hash,
                        'bucket1' => substr($hash, 0, 1),
                        'bucket2' => substr($hash, 0, 2),
                        'algorithm' => 'phash_small_local',
                        'image_file' => $file,
                        'computed_at' => now(),
                        'updated_at' => now(),
                        'created_at' => now(),
                    ];

                    $saved++;
                } catch (\Throwable $e) {
                    $failed++;

                    if ($logErrors) {
                        $msg = "Error hashing printing_id={$p->id} file={$file}: {$e->getMessage()}";
                        $this->warn($msg);
                        Log::warning($msg, [
                            'printing_id' => $p->id,
                            'file' => $file,
                            'exception' => get_class($e),
                        ]);
                    }
                }

                $bar->advance();
            }

            if ($rows && !$dryRun) {
                PrintingImageHash::upsert(
                    $rows,
                    ['game', 'algorithm', 'printing_id'],
                    ['phash', 'bucket1', 'bucket2', 'image_file', 'computed_at', 'updated_at']
                );
            }

            return true;
        });

        $bar->finish();
        $this->newLine(2);

        $this->info(
            "Listo. Procesados: {$processed} | Guardados: {$saved} | Missing: {$missing} | Fallidos: {$failed}" .
            ($dryRun ? " | (DRY-RUN sin escritura)" : "")
        );

        return self::SUCCESS;
    }


    // Encuentra archivo por ID probando extensiones.

    private function findFileById(string $dir, string $id, array $exts): ?string
    {
        foreach ($exts as $ext) {
            $ext = ltrim((string)$ext, '.');
            $candidate = $dir . DIRECTORY_SEPARATOR . $id . '.' . $ext;
            if (is_file($candidate)) {
                return $candidate;
            }
        }
        return null;
    }
}
