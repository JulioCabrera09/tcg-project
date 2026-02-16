<?php

namespace App\Services;

use App\Models\PrintingImageHash;

class YgoImageMatcher
{
    public function match(string $phash, int $limit = 5)
    {
        $bucket1 = substr($phash, 0, 1);
        $bucket2 = substr($phash, 0, 2);

        $maxDistance = config('ygo.phash.max');

        $candidates = PrintingImageHash::query()
            ->where('game', 'ygo')
            ->where('algorithm', 'phash_art_v1')
            ->whereNotNull('phash_art')
            ->where(function ($q) use ($bucket1, $bucket2) {
                $q->where('bucket2_art', $bucket2)
                ->orWhere('bucket1_art', $bucket1);
            })
            ->limit(500)
            ->get();

        return $candidates
            ->map(function ($row) use ($phash) {
                $distance = hammingHex($phash, $row->phash_art);

                return [
                    'printing_id' => $row->printing_id,
                    'distance' => $distance,
                    'level' => $this->level($distance),
                ];
            })
            ->filter(fn ($r) => $r['distance'] <= $maxDistance)
            ->sortBy('distance')
            ->take($limit)
            ->values();
    }


    protected function level(int $distance): string
    {
        return match (true) {
            $distance <= config('ygo.phash.strong') => 'strong',
            $distance <= config('ygo.phash.good')   => 'good',
            default                                 => 'weak',
        };
    }
}
