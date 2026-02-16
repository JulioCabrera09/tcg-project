<?php

namespace App\Console\Commands;

use App\Models\Printing;
use App\Models\PrintingImageHash;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Jenssegers\ImageHash\ImageHash;
use Jenssegers\ImageHash\Implementations\PerceptualHash;

class YgoBuildPrintingHashes extends Command
{
    protected $signature = 'ygo:build-printing-hashes
        {--chunk=200 : Printings por lote}
        {--only-missing : Solo genera hashes faltantes (phash)}
        {--only-missing-art : Solo genera hashes faltantes (phash_art)}
        {--limit=0 : Límite total (0 = sin límite)}
        {--concurrency=20 : Descargas en paralelo por lote (10-30 recomendado)}
        {--use=full : Fuente de imagen: full|small|cropped}
        {--mode=full : Modo hash: full|artwork}
        {--from-id=0 : Procesar desde printing_id (inclusive)}
        {--to-id=0 : Procesar hasta printing_id (inclusive, 0 = sin límite)}';

    protected $description = 'Genera pHash por Printing para reconocimiento por imagen (optimizado con descargas en paralelo)';

    public function handle(): int
    {
        $chunk = max(10, (int) $this->option('chunk'));
        $limit = max(0, (int) $this->option('limit'));
        $concurrency = min(50, max(1, (int) $this->option('concurrency')));

        $use = strtolower(trim((string) $this->option('use')));// full|small|cropped
        $mode = strtolower(trim((string) $this->option('mode')));// full|artwork

        if (!in_array($use, ['full', 'small', 'cropped'], true)) $use = 'full';
        if (!in_array($mode, ['full', 'artwork'], true)) $mode = 'full';

        $onlyMissing = (bool) $this->option('only-missing');
        $onlyMissingArt = (bool) $this->option('only-missing-art');

        $fromId = max(0, (int) $this->option('from-id'));
        $toId = max(0, (int) $this->option('to-id'));

        // Hasher
        $hasher = new ImageHash(new PerceptualHash());

        $q = Printing::query()
            ->where('game', 'ygo')
            ->whereNotNull('image_url')
            ->orderBy('id');

        if ($fromId > 0) $q->where('id', '>=', $fromId);
        if ($toId > 0) $q->where('id', '<=', $toId);

        // Filtros de "missing" según modo
        if ($mode === 'full' && $onlyMissing) {
            $q->whereDoesntHave('imageHash'); // relación imageHash -> printing_image_hashes
        }

        if ($mode === 'artwork' && $onlyMissingArt) {
            $q->whereHas('imageHash', function ($qq) {
                $qq->whereNull('phash_art');
            })->orWhereDoesntHave('imageHash');
        }

        if ($limit > 0) $q->limit($limit);

        $total = (clone $q)->count();
        $this->info("Printings a procesar: {$total} | use={$use} | mode={$mode} | concurrency={$concurrency}");

        if ($total === 0) {
            $this->info("Nada que procesar");
            return self::SUCCESS;
        }

        $bar = $this->output->createProgressBar($total);
        $bar->start();

        $processed = 0;
        $saved = 0;
        $failed = 0;

        $q->chunkById($chunk, function ($printings) use (
            $hasher, $use, $mode, $concurrency, $limit,
            &$processed, &$saved, &$failed, $bar
        ) {
            // Si ya alcanzamos limit global, cortar
            if ($limit > 0 && $processed >= $limit) {
                return false;
            }

            // Armar lista a descargar
            $items = [];
            foreach ($printings as $p) {
                if ($limit > 0 && $processed >= $limit) break;

                $url = $this->pickImageUrl($p, $use);
                if (!$url) {
                    $processed++;
                    $failed++;
                    $bar->advance();
                    continue;
                }

                $items[] = [
                    'printing' => $p,
                    'url' => $url,
                ];
            }

            if (!$items) {
                return true;
            }

            // Descargas en paralelo
            $responses = Http::timeout(15)
                ->retry(1, 200)
                ->pool(function ($pool) use ($items) {
                    foreach ($items as $it) {
                        $pool->as((string) $it['printing']->id)->get($it['url']);
                    }
             });

            $upsertRows = [];

            foreach ($items as $it) {
                $p = $it['printing'];
                $id = (string) $p->id;

                $processed++;

                try {
                    $resp = $responses[$id] ?? null;
                    if (!$resp || !$resp->ok()) {
                        $failed++;
                        $bar->advance();
                        continue;
                    }

                    $tmpPath = tempnam(sys_get_temp_dir(), 'tcgph_');
                    file_put_contents($tmpPath, $resp->body());

                    // Hash 64-bit => 16 hex chars
                    $hash = $hasher->hash($tmpPath)->toHex();

                    @unlink($tmpPath);

                    if (strlen($hash) !== 16) {
                        $failed++;
                        $bar->advance();
                        continue;
                    }

                    if ($mode === 'full') {
                        $upsertRows[] = [
                            'printing_id' => $p->id,
                            'game' => $p->game ?? 'ygo',
                            'phash' => $hash,
                            'bucket1' => substr($hash, 0, 1),
                            'bucket2' => substr($hash, 0, 2),
                            'algorithm' => 'phash_'.$use,
                            'image_url' => $it['url'],
                            'computed_at' => now(),
                            'updated_at' => now(),
                            'created_at' => now(),
                        ];
                    } else {
                        $upsertRows[] = [
                            'printing_id' => $p->id,
                            'game' => $p->game ?? 'ygo',
                            'phash_art' => $hash,
                            'bucket1_art' => substr($hash, 0, 1),
                            'bucket2_art' => substr($hash, 0, 2),
                            'algorithm' => 'phash_art_'.$use,
                            'image_url' => $it['url'],
                            'computed_at' => now(),
                            'updated_at' => now(),
                            'created_at' => now(),
                        ];
                    }

                    $saved++;
                } catch (\Throwable $e) {
                    $failed++;
                }

                $bar->advance();
            }

            if ($upsertRows) {
                $uniqueBy = ['printing_id'];
                $updateCols = array_keys($upsertRows[0]);
                $updateCols = array_values(array_diff($updateCols, ['printing_id', 'created_at']));

                PrintingImageHash::upsert($upsertRows, $uniqueBy, $updateCols);
            }

            return true;
        });

        $bar->finish();
        $this->newLine(2);

        $this->info("Listo. Procesados: {$processed} | Guardados: {$saved} | Fallidos: {$failed}");

        return self::SUCCESS;
    }

    private function pickImageUrl(Printing $p, string $use): ?string
    {
        if ($use === 'small' && !empty($p->image_url_small)) return $p->image_url_small;
        if ($use === 'cropped' && !empty($p->image_url_cropped)) return $p->image_url_cropped;

        return $p->image_url ?: null;
    }
}
