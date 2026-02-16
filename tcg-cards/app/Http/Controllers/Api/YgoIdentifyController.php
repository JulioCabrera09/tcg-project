<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Printing;
use App\Models\PrintingImageHash;
use Illuminate\Http\Request;
use Jenssegers\ImageHash\ImageHash;
use Jenssegers\ImageHash\Implementations\PerceptualHash;

class YgoIdentifyController extends Controller
{
    public function identifyByArt(Request $request)
    {
        $request->validate([
            'image' => ['required', 'file', 'image', 'max:8192'], // 8MB
            'game' => ['nullable', 'in:ygo'],
        ]);

        $game = $request->input('game', 'ygo');

        // 1) Guardar temporal
        $path = $request->file('image')->store('tmp-identify');
        $abs  = storage_path('app/' . $path);

        // 2) Calcular pHash
        $hasher = new ImageHash(new PerceptualHash());
        $hash = $hasher->hash($abs)->toHex();   // 16 hex

        if (strlen($hash) !== 16) {
            return response()->json([
                'ok' => false,
                'error' => 'hash_invalid',
            ], 422);
        }

        $bucket2 = substr($hash, 0, 2);

        // 3) Candidatos por bucket2 (rápido)
        $candidates = PrintingImageHash::query()
            ->where('game', $game)
            ->where('algorithm', 'phash_small_local')
            ->where('bucket2', $bucket2)
            ->limit(2500)
            ->get(['printing_id', 'phash']);

        if ($candidates->isEmpty()) {
            return response()->json([
                'ok' => true,
                'phash' => $hash,
                'matches' => [],
            ]);
        }

        // 4) Distancia Hamming
        $scores = [];
        foreach ($candidates as $c) {
            $d = $this->hammingHex64($hash, $c->phash);
            $scores[] = [
                'printing_id' => (int)$c->printing_id,
                'distance' => $d,
            ];
        }

        usort($scores, fn($a,$b) => $a['distance'] <=> $b['distance']);
        $top = array_slice($scores, 0, 10);

        // 5) Traer datos de Printing
        $printingIds = array_column($top, 'printing_id');
        $printings = Printing::query()
            ->whereIn('id', $printingIds)
            ->get()
            ->keyBy('id');

        $matches = [];
        foreach ($top as $t) {
            $p = $printings->get($t['printing_id']);
            if (!$p) continue;
            $matches[] = [
                'printing_id' => $p->id,
                'distance' => $t['distance'],
                'set_code' => $p->set_code ?? null,
                'rarity' => $p->rarity ?? null,
                'name' => $p->name ?? null,
                'passcode' => $p->passcode ?? null,
            ];
        }

        return response()->json([
            'ok' => true,
            'phash' => $hash,
            'bucket2' => $bucket2,
            'matches' => $matches,
        ]);
    }

    public function cardByPasscode(string $passcode, Request $request)
    {
        // Normaliza a solo dígitos
        $passcode = preg_replace('/\D+/', '', $passcode ?? '');
        if (strlen($passcode) !== 8) {
            return response()->json(['ok' => false, 'error' => 'passcode_invalid'], 422);
        }

        $locale = $request->query('locale', 'es'); // es/en
        $p = Printing::query()
            ->where('game', 'ygo')
            ->where('passcode', $passcode)
            ->first();

        if (!$p) return response()->json(['ok' => true, 'found' => false]);

        return response()->json([
            'ok' => true,
            'found' => true,
            'printing' => [
                'id' => $p->id,
                'passcode' => $passcode,
                'name' => $p->name ?? null,
            ],
            'locale' => $locale,
        ]);
    }

    private function hammingHex64(string $a, string $b): int
    {
        // 16 hex => 64-bit
        $ia = intval(hexdec($a));
        $ib = intval(hexdec($b));
        $x = $ia ^ $ib;

        // popcount
        $count = 0;
        while ($x) {
            $x &= ($x - 1);
            $count++;
        }
        return $count;
    }
}
