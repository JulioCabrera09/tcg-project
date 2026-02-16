<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Jenssegers\ImageHash\ImageHash;
use Jenssegers\ImageHash\Implementations\PerceptualHash;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;
use Illuminate\Support\Facades\DB;

class CardIdentifyArtController extends Controller
{
    public function identify(Request $request)
    {
        $request->validate([
            'image' => 'required|image|max:5120',
        ]);

        $manager = new ImageManager(new Driver());
        $hasher  = new ImageHash(new PerceptualHash());

        $img = $manager->read($request->file('image')->getPathname());

        // recorte igual al comando
        $img->crop(
            (int) ($img->width() * 0.8),
            (int) ($img->height() * 0.45),
            (int) ($img->width() * 0.1),
            (int) ($img->height() * 0.12)
        );

        $hash = $hasher->hash($img)->toHex();
        $bucket = substr($hash, 0, 2);

        $candidates = DB::table('printing_image_hashes')
            ->where('game', 'ygo')
            ->where('bucket2_art', $bucket)
            ->whereNotNull('phash_art')
            ->select('printing_id', 'phash_art')
            ->get();

        $best = null;
        $bestDistance = 999;

        foreach ($candidates as $c) {
            $distance = $this->hammingDistance($hash, $c->phash_art);
            if ($distance < $bestDistance) {
                $bestDistance = $distance;
                $best = $c;
            }
        }

        if ($best && $bestDistance <= 6) {
            return response()->json([
                'match' => true,
                'printing_id' => $best->printing_id,
                'distance' => $bestDistance,
            ]);
        }

        return response()->json([
            'match' => false,
        ]);
    }

    private function hammingDistance(string $a, string $b): int
    {
        $bin1 = $this->hexToBinary($a);
        $bin2 = $this->hexToBinary($b);

        $d = 0;
        for ($i = 0; $i < strlen($bin1); $i++) {
            if ($bin1[$i] !== $bin2[$i]) {
                $d++;
            }
        }
        return $d;
    }

    private function hexToBinary(string $hex): string
    {
        $bin = '';
        foreach (str_split($hex) as $c) {
            $bin .= str_pad(base_convert($c, 16, 2), 4, '0', STR_PAD_LEFT);
        }
        return $bin;
    }
}
