<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Models\YgoArtDuplicate;

class YgoDetectArtDuplicates extends Command
{
    protected $signature = 'ygo:detect-art-duplicates {--max-distance=8}';
    protected $description = 'Detecta artes duplicados usando pHash';

    public function handle(): int
    {
        $maxDistance = (int) $this->option('max-distance');

        $this->info("Buscando duplicados (distancia <= {$maxDistance})...");

        $buckets = DB::table('printing_image_hashes')
            ->where('game', 'ygo')
            ->whereNotNull('phash_art')
            ->select('bucket2_art')
            ->distinct()
            ->pluck('bucket2_art');

        foreach ($buckets as $bucket) {

            $printings = DB::table('printing_image_hashes')
                ->where('game', 'ygo')
                ->where('bucket2_art', $bucket)
                ->whereNotNull('phash_art')
                ->select('printing_id', 'phash_art')
                ->get()
                ->values();

        }


        $total = $printings->count();
        $this->info("Printings a comparar: {$total}");

        $bar = $this->output->createProgressBar($total);
        $bar->start();

        $count = $printings->count();

        for ($i = 0; $i < $count; $i++) {
            $a = $printings[$i];

            for ($j = $i + 1; $j < $count; $j++) {
                $b = $printings[$j];

                $distance = $this->hammingDistance(
                    $a->phash_art,
                    $b->phash_art
                );

                if ($distance <= $maxDistance) {
                    $idA = min($a->printing_id, $b->printing_id);
                    $idB = max($a->printing_id, $b->printing_id);

                    YgoArtDuplicate::updateOrCreate(
                        [
                            'printing_id' => $idA,
                            'duplicate_printing_id' => $idB,
                        ],
                        [
                            'distance' => $distance,
                        ]
                    );
                }
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->info('Detección de artes duplicados finalizada.');

        return Command::SUCCESS;
    }

    private function hammingDistance(string $hash1, string $hash2): int
    {
        $bin1 = $this->hexToBinary($hash1);
        $bin2 = $this->hexToBinary($hash2);

        $distance = 0;
        $length = min(strlen($bin1), strlen($bin2));

        for ($i = 0; $i < $length; $i++) {
            if ($bin1[$i] !== $bin2[$i]) {
                $distance++;
            }
        }

        return $distance;
    }

    private function hexToBinary(string $hex): string
    {
        $bin = '';
        foreach (str_split($hex) as $char) {
            $bin .= str_pad(
                base_convert($char, 16, 2),
                4,
                '0',
                STR_PAD_LEFT
            );
        }
        return $bin;
    }
}
