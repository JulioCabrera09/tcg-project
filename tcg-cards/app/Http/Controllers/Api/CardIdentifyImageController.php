<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Card;
use App\Models\Printing;
use App\Services\PricingService;
use Illuminate\Http\Request;
use Jenssegers\ImageHash\ImageHash;
use Jenssegers\ImageHash\Implementations\PerceptualHash;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class CardIdentifyImageController extends Controller
{
    // Umbrales más balanceados
    private const THRESHOLDS = [
        'artwork' => [
            'auto_match' => 6,
            'candidate_max' => 18,
            'opencv_min_score' => 0.75,
        ],
        'full' => [
            'auto_match' => 8,
            'candidate_max' => 20,
            'opencv_min_score' => 0.80,
        ]
    ];

    public function identify(Request $request)
    {
        $data = $request->validate([
            'image' => ['required', 'file', 'image', 'max:10240'],
            'game' => ['nullable', 'string', 'max:10'],
            'language' => ['nullable', 'string', 'max:10'],
            'mode' => ['nullable', 'string'],
            'set_code' => ['nullable', 'string'],
            'passcode' => ['nullable', 'string'],
        ]);

        $game = $data['game'] ?? 'ygo';
        $pricing = app(PricingService::class);
        $file = $request->file('image');
        $tmpPath = $file->getRealPath();

        // MODO HÍBRIDO: OCR AUTOMÁTICO + IMAGEN
        $ocrData = $this->extractOCRFromImage($tmpPath);
        
        Log::info("OCR extraído", [
            'passcode' => $ocrData['passcode'] ?? 'no detectado',
            'set_code' => $ocrData['set_code'] ?? 'no detectado',
            'name' => $ocrData['card_name'] ?? 'no detectado'
        ]);

        // PRIORIDAD 1: Si OCR encontró set_code → MATCH DIRECTO
        if (!empty($ocrData['set_code'])) {
            $setCodeMatch = $this->trySetCodeMatch($ocrData['set_code'], $game, $pricing);
            if ($setCodeMatch) {
                return $setCodeMatch;
            }
        }

        // PRIORIDAD 2: Si OCR encontró passcode → FILTRAR candidatos
        $passcodeFilter = $ocrData['passcode'] ?? $data['passcode'] ?? null;
        $cardIdFilter = null;
        $cardName = null;
        
        if ($passcodeFilter) {
            $card = Card::where('passcode', $passcodeFilter)
                       ->where('game', $game)
                       ->first();
            
            if ($card) {
                $cardIdFilter = $card->id;
                $cardName = $card->name;
                Log::info("🎯 Carta encontrada por passcode", [
                    'card_id' => $card->id,
                    'name' => $card->name
                ]);
            }
        }

        // MATCHING VISUAL (con filtro de passcode si existe)
        $mode = strtolower(trim($data['mode'] ?? 'full'));
        if (!in_array($mode, ['artwork', 'full'], true)) {
            $mode = 'full';
        }

        $defaultAlgorithm = 'phash_small_local';
        [$hashColumn, $bucket1Col, $bucket2Col, $algorithm, $effectiveMode] = 
            $this->resolveModeColumns($mode, $defaultAlgorithm);

        // Procesar imagen
        $manager = new ImageManager(new Driver());
        $imgInstance = $manager->read($tmpPath);

        if ($effectiveMode === 'artwork') {
            $imgInstance->crop(
                (int) ($imgInstance->width() * 0.8),
                (int) ($imgInstance->height() * 0.45),
                (int) ($imgInstance->width() * 0.1),
                (int) ($imgInstance->height() * 0.12)
            );
        }

        $hasher = new ImageHash(new PerceptualHash());
        $queryHash = $hasher->hash($imgInstance)->toHex();

        if (!is_string($queryHash) || strlen($queryHash) !== 16) {
            // Si se encuentra passcode, devolver candidatos de esa carta
            if ($cardIdFilter) {
                return $this->returnPasscodeCandidates($cardIdFilter, $game, $ocrData);
            }
            
            return response()->json([
                'found' => false,
                'match_type' => 'error',
                'message' => 'Error al procesar la imagen.',
            ], 200);
        }

        $bucket2 = substr($queryHash, 0, 2);
        $bucket1 = substr($queryHash, 0, 1);

        $autoThreshold = self::THRESHOLDS[$mode]['auto_match'];
        $candidateThreshold = self::THRESHOLDS[$mode]['candidate_max'];
        $opencvMinScore = self::THRESHOLDS[$mode]['opencv_min_score'];

        // Búsqueda en Buckets (CON FILTRO DE CARD_ID SI EXISTE)
        $rows = $this->rowsForBucket2($game, $bucket2, $hashColumn, $bucket2Col, $algorithm, $cardIdFilter);

        if ($rows->count() < 200) {
            $rows = $this->rowsForBucket1($game, $bucket1, $hashColumn, $bucket1Col, $algorithm, $cardIdFilter);
        }

        if ($rows->isEmpty()) {
            $rows = $this->rowsForGame($game, $hashColumn, $algorithm, $cardIdFilter);
        }

        // Fallback Artwork -> Full
        if ($mode === 'artwork' && $rows->isEmpty()) {
            $mode = 'full';
            [$hashColumn, $bucket1Col, $bucket2Col, $algorithm, $effectiveMode] = 
                $this->resolveModeColumns('full', $defaultAlgorithm);
            
            $autoThreshold = self::THRESHOLDS['full']['auto_match'];
            $candidateThreshold = self::THRESHOLDS['full']['candidate_max'];
            $opencvMinScore = self::THRESHOLDS['full']['opencv_min_score'];

            $rows = $this->rowsForBucket2($game, $bucket2, $hashColumn, $bucket2Col, $algorithm, $cardIdFilter);
            if ($rows->count() < 200) {
                $rows = $this->rowsForBucket1($game, $bucket1, $hashColumn, $bucket1Col, $algorithm, $cardIdFilter);
            }
            if ($rows->isEmpty()) {
                $rows = $this->rowsForGame($game, $hashColumn, $algorithm, $cardIdFilter);
            }
        }

        if ($rows->isEmpty()) {
            // Si se encuentra passcode pero no hay imágenes en BD, devolver candidatos por passcode solo
            if ($cardIdFilter) {
                return $this->returnPasscodeCandidates($cardIdFilter, $game, $ocrData);
            }
            
            return response()->json([
                'found' => false,
                'match_type' => 'no_data',
                'message' => 'No hay imágenes de referencia para comparar. Intenta buscar por código.',
                'ocr_data' => $ocrData,
            ], 200);
        }

        // Calcular distancias
        $candidates = [];
        foreach ($rows as $r) {
            $dbHash = $r->{$hashColumn} ?? null;
            if (!$dbHash || strlen((string)$dbHash) !== 16) continue;

            $dist = $this->hammingHex64($queryHash, (string)$dbHash);
            $candidates[] = [
                'printing_id' => (int) $r->printing_id,
                'distance' => $dist,
            ];
        }

        usort($candidates, fn($a, $b) => $a['distance'] <=> $b['distance']);
        $top = array_slice($candidates, 0, 10); // Top 10 para tener más opciones

        if (empty($top)) {
            if ($cardIdFilter) {
                return $this->returnPasscodeCandidates($cardIdFilter, $game, $ocrData);
            }
            return response()->json([
                'found' => false, 
                'message' => 'Sin candidatos válidos.',
                'ocr_data' => $ocrData,
            ], 200);
        }

        $best = $top[0];
        $opencvMatchFound = false;
        $opencvConfidence = 0;

        // Refinamiento OpenCV
        $needsOpenCV = $best['distance'] > 5 && $best['distance'] <= 15 &&
                      (count($top) > 1 && ($top[1]['distance'] - $best['distance']) < 3);
        
        if ($needsOpenCV) {
            try {
                $cvCandidates = $this->prepareOpenCVCandidates(array_slice($top, 0, 5));
                
                if (!empty($cvCandidates)) {
                    $scriptPath = base_path('opencv_match.py'); 
                    if (!file_exists($scriptPath)) {
                        $scriptPath = base_path('opencv_match_fixed.py');
                    }
                    
                    if (file_exists($scriptPath)) {
                        $jsonInput = json_encode($cvCandidates);
                        $cmd = "python3 " . escapeshellarg($scriptPath) . " " . escapeshellarg($tmpPath) . " " . escapeshellarg($jsonInput) . " 2>&1";
                        $output = shell_exec($cmd);
                        $result = json_decode($output, true);

                        if ($result && 
                            isset($result['match']) && 
                            $result['match'] === true &&
                            isset($result['score']) &&
                            $result['score'] >= $opencvMinScore) {
                            
                            $best = ['printing_id' => $result['id'], 'distance' => 0]; 
                            $effectiveMode = 'opencv_verified';
                            $opencvMatchFound = true;
                            $opencvConfidence = $result['score'];
                            
                            Log::info("OpenCV Match confirmado", [
                                'printing_id' => $result['id'],
                                'score' => $result['score'],
                            ]);
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::error("Python CV Error: " . $e->getMessage());
            }
        }

        // DECISIÓN FINAL - MÁS PERMISIVA
        
        // CASO 1: OpenCV confirmó con alta confianza
        if ($opencvMatchFound) {
            $printing = Printing::with(['card', 'set'])->find($best['printing_id']);
            if ($printing) {
                $latest = $pricing->latestPricesBySource($printing->id);
                return response()->json([
                    'found' => true,
                    'match_type' => 'hybrid_opencv',
                    'confidence' => $opencvConfidence,
                    'ocr_assisted' => !empty($passcodeFilter),
                    'printing' => $this->printingPayload($printing, $latest, $pricing),
                ]);
            }
        }
        
        // CASO 2: Hash distance muy baja (casi perfecto)
        if ($best['distance'] <= $autoThreshold) {
            $printing = Printing::with(['card', 'set'])->find($best['printing_id']);
            if ($printing) {
                $latest = $pricing->latestPricesBySource($printing->id);
                return response()->json([
                    'found' => true,
                    'match_type' => 'hybrid_hash',
                    'confidence' => $this->calculateHashConfidence($best['distance'], $mode),
                    'ocr_assisted' => !empty($passcodeFilter),
                    'printing' => $this->printingPayload($printing, $latest, $pricing),
                ]);
            }
        }

        // CASO 3: SIEMPRE mostrar candidatos (incluso si la distancia es alta)
        // La clave es dar opciones al usuario en lugar de rechazar
        $printingIds = array_map(fn($x) => $x['printing_id'], $top);
        $printings = Printing::with(['card', 'set'])
            ->where('game', $game)
            ->whereIn('id', $printingIds)
            ->get();
            
        $sortedPrintings = $printings->sortBy(function($p) use ($printingIds) {
            return array_search($p->id, $printingIds);
        });

        $enrichedCandidates = $this->formatCandidatesWithScores($sortedPrintings, $top);

        // Construir mensaje informativo
        $message = 'Posibles coincidencias detectadas. Selecciona la correcta.';
        
        if (!empty($cardName)) {
            $message = "Carta identificada: {$cardName}. Selecciona la edición correcta.";
        } else if (!empty($passcodeFilter)) {
            $message = "Passcode detectado. Selecciona la edición correcta.";
        } else if ($best['distance'] > $candidateThreshold) {
            $message = "La imagen es difícil de identificar. Estas son las mejores coincidencias:";
        }

        return response()->json([
            'found' => false,
            'match_type' => 'hybrid_candidates',
            'message' => $message,
            'candidates' => $enrichedCandidates,
            'ocr_data' => $ocrData,
            'debug' => [
                'best_distance' => $best['distance'],
                'total_candidates' => count($enrichedCandidates),
                'mode' => $mode,
                'passcode_filtered' => !empty($cardIdFilter),
            ]
        ], 200);
    }
    // MÉTODOS DE OCR
    
    private function extractOCRFromImage(string $imagePath): array
    {
        $result = [
            'passcode' => null,
            'set_code' => null,
            'card_name' => null,
        ];

        try {
            // Intentar con script Python de OCR
            $scriptPath = base_path('ocr_extract.py');
            
            if (file_exists($scriptPath)) {
                $cmd = "python3 " . escapeshellarg($scriptPath) . " " . escapeshellarg($imagePath) . " 2>&1";
                $output = shell_exec($cmd);
                $parsed = json_decode($output, true);
                
                if ($parsed && is_array($parsed)) {
                    $result = array_merge($result, $parsed);
                    return $result;
                }
            }

            // Fallback: Tesseract directo
            if (class_exists(\thiagoalessio\TesseractOCR\TesseractOCR::class)) {
                $text = (new \thiagoalessio\TesseractOCR\TesseractOCR($imagePath))
                    ->lang('eng')
                    ->run();
                
                $result['passcode'] = $this->extractPasscodeFromText($text);
                $result['set_code'] = $this->extractSetCodeFromText($text);
                $result['card_name'] = $this->extractCardNameFromText($text);
            }

        } catch (\Throwable $e) {
            Log::error("OCR extraction error: " . $e->getMessage());
        }

        return $result;
    }

    private function extractPasscodeFromText(string $text): ?string
    {
        if (preg_match('/\b(\d{8})\b/', $text, $matches)) {
            return $matches[1];
        }
        return null;
    }

    private function extractSetCodeFromText(string $text): ?string
    {
        $normalized = strtoupper(str_replace([' ', '\n', '\t', '—', '–'], '', $text));
        
        if (preg_match('/([A-Z0-9]{2,8})-?(EN|SP|DE|FR|IT|PT)(\d{2,4})/', $normalized, $matches)) {
            $prefix = $matches[1];
            $lang = $matches[2];
            $num = $matches[3];
            return "{$prefix}-{$lang}{$num}";
        }
        
        return null;
    }

    private function extractCardNameFromText(string $text): ?string
    {
        $lines = explode("\n", $text);
        foreach ($lines as $line) {
            $line = trim($line);
            if (preg_match('/^\d{8}$/', $line)) continue;
            if (preg_match('/^[A-Z0-9]{2,8}-[A-Z]{2}\d{2,4}$/', $line)) continue;
            if (strlen($line) > 3 && strlen($line) < 50) {
                return $line;
            }
        }
        return null;
    }

    private function trySetCodeMatch(string $setCode, string $game, PricingService $pricing)
    {
        try {
            $printing = Printing::with(['card', 'set'])
                ->where('game', $game)
                ->where('set_code', $setCode)
                ->first();

            if ($printing) {
                $latest = $pricing->latestPricesBySource($printing->id);
                Log::info("Match exacto por set_code", ['set_code' => $setCode]);
                
                return response()->json([
                    'found' => true,
                    'match_type' => 'hybrid_setcode',
                    'confidence' => 1.0,
                    'printing' => $this->printingPayload($printing, $latest, $pricing),
                ]);
            }
        } catch (\Throwable $e) {
            Log::error("Error en trySetCodeMatch: " . $e->getMessage());
        }

        return null;
    }

    private function returnPasscodeCandidates(int $cardId, string $game, array $ocrData)
    {
        $printings = Printing::with(['card', 'set'])
            ->where('card_id', $cardId)
            ->where('game', $game)
            ->orderBy('release_date', 'desc')
            ->limit(20)
            ->get();

        if ($printings->isEmpty()) {
            return response()->json([
                'found' => false,
                'message' => 'Carta identificada por passcode pero sin impresiones en BD.',
                'ocr_data' => $ocrData,
            ], 200);
        }

        $card = Card::find($cardId);

        return response()->json([
            'found' => false,
            'match_type' => 'hybrid_passcode',
            'message' => "Carta identificada: {$card->name}. Selecciona la edición correcta.",
            'candidates' => $this->formatCandidates($printings),
            'ocr_data' => $ocrData,
        ]);
    }

    // HELPERS

    private function rowsForBucket2($game, $bucket2, $hashColumn, $bucket2Col, $algorithm, $cardIdFilter = null)
    {
        $q = DB::table('printing_image_hashes as pih')
            ->join('printings as p', 'pih.printing_id', '=', 'p.id')
            ->where('pih.game', $game)
            ->whereNotNull($hashColumn)
            ->where($bucket2Col, $bucket2)
            ->select(['pih.printing_id', "pih.{$hashColumn}"]);
        
        if ($algorithm) $q->where('pih.algorithm', $algorithm);
        if ($cardIdFilter) $q->where('p.card_id', $cardIdFilter);
        
        return $q->get();
    }

    private function rowsForBucket1($game, $bucket1, $hashColumn, $bucket1Col, $algorithm, $cardIdFilter = null)
    {
        $q = DB::table('printing_image_hashes as pih')
            ->join('printings as p', 'pih.printing_id', '=', 'p.id')
            ->where('pih.game', $game)
            ->whereNotNull($hashColumn)
            ->where($bucket1Col, $bucket1)
            ->select(['pih.printing_id', "pih.{$hashColumn}"]);
        
        if ($algorithm) $q->where('pih.algorithm', $algorithm);
        if ($cardIdFilter) $q->where('p.card_id', $cardIdFilter);
        
        return $q->get();
    }

    private function rowsForGame($game, $hashColumn, $algorithm, $cardIdFilter = null)
    {
        $q = DB::table('printing_image_hashes as pih')
            ->join('printings as p', 'pih.printing_id', '=', 'p.id')
            ->where('pih.game', $game)
            ->whereNotNull($hashColumn)
            ->select(['pih.printing_id', "pih.{$hashColumn}"]);
        
        if ($algorithm) $q->where('pih.algorithm', $algorithm);
        if ($cardIdFilter) $q->where('p.card_id', $cardIdFilter);
        
        return $q->get();
    }

    private function formatCandidates($printings)
    {
        return $printings->map(function ($p) {
            return [
                'score' => 0, 
                'printing' => [
                    'id' => $p->id,
                    'game' => $p->game,
                    'set_code' => $p->set_code,
                    'rarity' => $p->rarity,
                    'language' => $p->language,
                    'edition' => $p->edition,
                    'image_url' => $p->image_url ?: ($p->card->image_url ?? null),
                ],
                'card' => [
                    'id' => $p->card->id,
                    'name' => $p->card->name,
                ],
                'set' => [
                    'id' => $p->set->id,
                    'name' => $p->set->name,
                    'code' => $p->set->code ?? '',
                ],
            ];
        })->values();
    }

    private function formatCandidatesWithScores($printings, array $topCandidates)
    {
        $distanceMap = [];
        foreach ($topCandidates as $candidate) {
            $distanceMap[$candidate['printing_id']] = $candidate['distance'];
        }

        return $printings->map(function ($p) use ($distanceMap) {
            $distance = $distanceMap[$p->id] ?? 999;
            $confidence = $this->calculateHashConfidence($distance, 'full');
            
            return [
                'score' => round($confidence, 2),
                'distance' => $distance,
                'printing' => [
                    'id' => $p->id,
                    'game' => $p->game,
                    'set_code' => $p->set_code,
                    'rarity' => $p->rarity,
                    'language' => $p->language,
                    'edition' => $p->edition,
                    'image_url' => $p->image_url ?: ($p->card->image_url ?? null),
                ],
                'card' => [
                    'id' => $p->card->id,
                    'name' => $p->card->name,
                ],
                'set' => [
                    'id' => $p->set->id,
                    'name' => $p->set->name,
                    'code' => $p->set->code ?? '',
                ],
            ];
        })->values();
    }

    private function calculateHashConfidence(int $distance, string $mode): float
    {
        if ($distance === 0) return 1.0;
        if ($distance >= 32) return 0.0;
        
        $normalized = 1 - ($distance / 32);
        return max(0, min(1, $normalized));
    }

    private function resolveModeColumns(string $mode, string $defaultAlgorithm): array
    {
        if ($mode === 'artwork') {
            if ($this->hasArtworkHashes()) {
                return ['phash_art', 'bucket1_art', 'bucket2_art', 'phash_artwork', 'artwork'];
            }
            return ['phash', 'bucket1', 'bucket2', $defaultAlgorithm, 'full'];
        }
        return ['phash', 'bucket1', 'bucket2', $defaultAlgorithm, 'full'];
    }

    private function hasArtworkHashes(): bool
    {
        try {
            return DB::table('printing_image_hashes')->whereNotNull('phash_art')->limit(1)->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function printingPayload(Printing $p, $latestBySource, PricingService $pricing): array
    {
        $pricesArr = $pricing->pricesPayload($latestBySource);
        return [
            'id' => $p->id,
            'game' => $p->game,
            'set_code' => $p->set_code,
            'rarity' => $p->rarity,
            'language' => $p->language,
            'edition' => $p->edition,
            'image_url' => $p->image_url ?: $p->card->image_url,
            'card' => [
                'id' => $p->card->id,
                'game' => $p->card->game,
                'passcode' => $p->card->passcode,
                'name' => $p->card->name,
                'description' => $p->card->description,
                'atk' => $p->card->atk,
                'def' => $p->card->def,
            ],
            'set' => [
                'id' => $p->set->id,
                'game' => $p->set->game,
                'name' => $p->set->name,
                'release_date' => $p->set->release_date,
            ],
            'prices' => $pricesArr,
            'market_recommendation' => $pricing->marketRecommendation($pricesArr),
            'prices_last_updated' => $pricing->pricesLastUpdated($latestBySource),
            'fx_last_updated' => $pricing->fxLastUpdated(),
        ];
    }

    private function hammingHex64(string $a, string $b): int
    {
        $a = strtolower(trim($a));
        $b = strtolower(trim($b));
        if (strlen($a) !== 16 || strlen($b) !== 16) return 9999;
        
        static $pop = null;
        if ($pop === null) {
            $pop = [];
            for ($i = 0; $i < 256; $i++) $pop[$i] = substr_count(decbin($i), '1');
        }
        $dist = 0;
        for ($i = 0; $i < 16; $i += 2) {
            $ba = hexdec(substr($a, $i, 2));
            $bb = hexdec(substr($b, $i, 2));
            $dist += $pop[$ba ^ $bb];
        }
        return $dist;
    }

    private function prepareOpenCVCandidates(array $topCandidates): array
    {
        $ids = array_column($topCandidates, 'printing_id');
        $printings = Printing::whereIn('id', $ids)->get();
        
        $list = [];
        foreach ($printings as $p) {
            if (!empty($p->image_path) && file_exists(storage_path('app/' . $p->image_path))) {
                $list[] = ['id' => $p->id, 'path' => storage_path('app/' . $p->image_path)];
            }
        }
        return $list;
    }
}