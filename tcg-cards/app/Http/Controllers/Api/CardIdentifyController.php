<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Card;
use App\Models\Printing;
use App\Services\PricingService;
use Illuminate\Http\Request;

class CardIdentifyController extends Controller
{
    public function identify(Request $request)
    {
        $data = $request->validate([
            'game' => ['nullable', 'string', 'max:10'],
            'set_code' => ['nullable', 'string', 'max:50'],
            'passcode' => ['nullable', 'string', 'max:20'],
            'name' => ['nullable', 'string', 'max:255'],
            'language' => ['nullable', 'string', 'max:10'],

            // flags
            'include_prices' => ['nullable'],
            'include_printings' => ['nullable'],
        ]);

        $game = $data['game'] ?? 'ygo';
        $language = $data['language'] ?? null;

        $includePrices = filter_var($data['include_prices'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $includePrintings = filter_var($data['include_printings'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $pricing = app(PricingService::class);

        // =========================
        // 1) Identify by set_code
        // =========================
        if (!empty($data['set_code'])) {
            $setCode = strtoupper(trim($data['set_code']));

            $printingQ = Printing::with(['card','set'])
                ->where('game', $game)
                ->where('set_code', $setCode);

            if ($language) {
                $printingQ->where('language', $language);
            }

            $printing = $printingQ->first();

            // fallback SP/ES => EN (solo si no encontró)
            if (!$printing) {
                $fallback = $this->fallbackSetCodeToEnglish($setCode);
                if ($fallback) {
                    $printing = Printing::with(['card','set'])
                        ->where('game', $game)
                        ->where('set_code', $fallback)
                        ->first();

                    if ($printing) {
                        $latest = $includePrices ? $pricing->latestPricesBySource($printing->id) : collect();
                        return response()->json([
                            'found' => true,
                            'match_type' => 'set_code_fallback',
                            'requested_set_code' => $setCode,
                            'resolved_set_code' => $fallback,
                            'note' => 'No tenemos esa impresión SP/ES en la BD todavía; mostrando equivalente EN.',
                            'printing' => $this->printingPayload($printing, $latest, $pricing, $includePrices),
                        ]);
                    }
                }

                return response()->json([
                    'found' => false,
                    'match_type' => 'set_code',
                    'message' => 'No se encontró ese set_code todavía.',
                ], 404);
            }

            $latest = $includePrices ? $pricing->latestPricesBySource($printing->id) : collect();

            return response()->json([
                'found' => true,
                'match_type' => 'set_code',
                'printing' => $this->printingPayload($printing, $latest, $pricing, $includePrices),
            ]);
        }

        // =========================
        // 2) Identify by passcode
        // =========================
        if (!empty($data['passcode'])) {
            $passcode = preg_replace('/\D+/', '', (string) $data['passcode']);

            $passcodesToTry = [$passcode];
            if (strlen($passcode) === 7) {
                $passcodesToTry[] = '0' . $passcode;
            }

            $card = Card::query()
                ->where('game', $game)
                ->whereIn('passcode', $passcodesToTry)
                ->first();

            if (!$card) {
                return response()->json([
                    'found' => false,
                    'match_type' => 'passcode',
                    'message' => 'No se encontró ese passcode todavía. Tal vez no se ha sincronizado o el OCR leyó mal.',
                ], 404);
            }

            $resp = [
                'found' => true,
                'match_type' => 'passcode',
                'card' => [
                    'id' => $card->id,
                    'game' => $card->game,
                    'passcode' => $card->passcode,
                    'name' => $card->name,
                    'description' => $card->description,
                    'atk' => $card->atk,
                    'def' => $card->def,
                    'image_url' => $card->image_url,
                ],
            ];

            if ($includePrintings) {
                $printings = Printing::with(['set'])
                    ->where('game', $game)
                    ->where('card_id', $card->id)
                    ->orderBy('set_code')
                    ->limit(200)
                    ->get();

                $resp['printings'] = $printings->map(function ($p) {
                    return [
                        'id' => $p->id,
                        'game' => $p->game,
                        'set_code' => $p->set_code,
                        'rarity' => $p->rarity,
                        'language' => $p->language,
                        'edition' => $p->edition,
                        'image_url' => $p->image_url ?: $p->card?->image_url,
                        'set' => [
                            'id' => $p->set?->id,
                            'game' => $p->set?->game,
                            'name' => $p->set?->name,
                            'release_date' => $p->set?->release_date,
                        ],
                    ];
                })->values();
            }

            return response()->json($resp);
        }

        // =========================
        // 3) Fallback by name (simple)
        // =========================
        if (!empty($data['name'])) {
            $q = trim((string) $data['name']);

            $candidates = Printing::with(['card','set'])
                ->where('game', $game)
                ->whereHas('card', fn($qq) => $qq->where('name', 'ILIKE', "%{$q}%"))
                ->limit(5)
                ->get();

            $pricing = app(PricingService::class);

            return response()->json([
                'found' => $candidates->isNotEmpty(),
                'match_type' => 'name',
                'candidates' => $candidates->map(function ($p) use ($pricing, $includePrices) {
                    $latest = $includePrices ? $pricing->latestPricesBySource($p->id) : collect();
                    return $this->printingPayload($p, $latest, $pricing, $includePrices);
                })->values(),
            ]);
        }

        return response()->json([
            'found' => false,
            'message' => 'Envía set_code, passcode o name.',
        ], 422);
    }

    private function printingPayload(Printing $p, $latestBySource, PricingService $pricing, bool $includePrices): array
    {
        $pricesArr = $includePrices ? $pricing->pricesPayload($latestBySource) : [];
        $market = $includePrices ? $pricing->marketRecommendation($pricesArr) : null;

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
            'market_recommendation' => $market,

            'prices_last_updated' => $includePrices ? $pricing->pricesLastUpdated($latestBySource) : null,
            'fx_last_updated' => $includePrices ? $pricing->fxLastUpdated() : null,
        ];
    }

    private function fallbackSetCodeToEnglish(string $setCode): ?string
    {
        $setCode = strtoupper(trim($setCode));

        // SP o ES (OCR a veces da ES) => EN
        if (preg_match('/^([A-Z0-9]+)-(SP|ES)(\d{2,4})$/', $setCode, $m)) {
            return $m[1] . '-EN' . $m[3];
        }

        return null;
    }
}
