<?php

namespace App\Console\Commands;

use App\Models\Printing;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class YgoExportPrintingImageList extends Command
{
    protected $signature = 'ygo:export-image-list
        {--use=small : full|small|cropped}
        {--only-missing : Solo exporta printings sin hash}
        {--limit=0 : Limite (0 sin limite)}';

    protected $description = 'Exporta una lista de URLs (printing_id + url) para descargar en paralelo fuera de PHP';

    public function handle(): int
    {
        $use = strtolower(trim((string)$this->option('use')));
        if (!in_array($use, ['full','small','cropped'], true)) $use = 'small';

        $onlyMissing = (bool)$this->option('only-missing');
        $limit = max(0, (int)$this->option('limit'));

        $q = Printing::query()
            ->where('game', 'ygo')
            ->whereNotNull('image_url')
            ->orderBy('id');

        if ($onlyMissing) {
            $q->whereDoesntHave('imageHash');
        }

        if ($limit > 0) $q->limit($limit);

        $rows = $q->get(['id','image_url','image_url_small','image_url_cropped']);

        $dir = storage_path('app/tcg-images');
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        $out = storage_path('app/printings_download_list.txt');
        $fh = fopen($out, 'w');

        $count = 0;
        foreach ($rows as $p) {
            $url = $this->pickUrl($p, $use);
            if (!$url) continue;

            // Guardaremos como: storage/app/tcg-images/<id>.jpg
            $target = $dir . DIRECTORY_SEPARATOR . $p->id . '.jpg';

            // Formato aria2: URL \t OUTFILE
            fwrite($fh, $url . PHP_EOL);
            fwrite($fh, "  out={$p->id}.jpg" . PHP_EOL);
            fwrite($fh, "  dir=" . str_replace('\\', '/', $dir) . PHP_EOL);
            $count++;
        }

        fclose($fh);

        $this->info("Listo. Exportadas {$count} lineas a: {$out}");
        $this->info("Carpeta destino: {$dir}");

        return self::SUCCESS;
    }

    private function pickUrl($p, string $use): ?string
    {
        if ($use === 'small' && !empty($p->image_url_small)) return $p->image_url_small;
        if ($use === 'cropped' && !empty($p->image_url_cropped)) return $p->image_url_cropped;
        return $p->image_url ?: null;
    }
}
