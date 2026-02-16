<?php

namespace App\Services;

use App\Models\FxRate;
use App\Models\PriceSnapshot;
use Illuminate\Support\Collection;

class PricingService
{

    // Trae el último snapshot por source para un printing (Postgres: DISTINCT ON).
    
    public function latestPricesBySource(int $printingId): Collection
    {
        return PriceSnapshot::query()
            ->with('priceSource')
            ->where('printing_id', $printingId)
            ->selectRaw('DISTINCT ON (price_source_id) *')
            ->orderBy('price_source_id')
            ->orderByDesc('captured_at')
            ->get();
    }

    // Convierte snapshots a array, agregando price_mxn.

    public function pricesPayload(Collection $latestBySource): array
    {
        return $latestBySource->map(function ($s) {
            $amount = is_numeric($s->price) ? (float) $s->price : null;
            $conv = $this->convertToMxn($amount, $s->currency);

            return [
                'source' => $s->priceSource?->name,
                'source_key' => $s->priceSource?->key,

                'price' => $amount,
                'currency' => $s->currency,

                'price_mxn' => $conv['mxn'] === null ? null : round($conv['mxn'], 2),
                'mxn_rate_used' => $conv['rate'],

                'low' => $s->low ?? null,
                'mid' => $s->mid ?? null,
                'high' => $s->high ?? null,
                'captured_at' => optional($s->captured_at)->toISOString(),
            ];
        })->values()->all();
    }

    public function pricesLastUpdated(Collection $latestBySource): ?string
    {
        return optional($latestBySource->max('captured_at'))?->toISOString();
    }

    public function fxLastUpdated(): ?string
    {
        return optional($this->getFxRatesToMxn()['_captured_at'] ?? null)?->toISOString();
    }


    // Calcula promedio/mediana/rango y recomendación buy/sell en MXN.

    public function marketRecommendation(array $pricesArr): array
    {
        $vals = [];

        foreach ($pricesArr as $p) {
            $mxn = $p['price_mxn'] ?? null;
            if (is_numeric($mxn)) {
                $v = (float) $mxn;
                if ($v > 0) $vals[] = $v;
            }
        }

        sort($vals);
        $count = count($vals);

        if ($count === 0) {
            return [
                'currency' => 'MXN',
                'sources_used' => 0,
                'average_mxn' => null,
                'median_mxn' => null,
                'min_mxn' => null,
                'max_mxn' => null,
                'recommended_mxn' => null,
                'recommended_buy_mxn' => null,
                'recommended_sell_mxn' => null,
                'note' => 'No hay precios válidos para calcular promedio.',
            ];
        }

        $avg = array_sum($vals) / $count;

        $median = ($count % 2 === 1)
            ? $vals[intdiv($count, 2)]
            : (($vals[$count / 2 - 1] + $vals[$count / 2]) / 2);

        $min = $vals[0];
        $max = $vals[$count - 1];

        $recommended = $avg;
        $buy = $recommended * 0.95;
        $sell = $recommended * 1.05;

        return [
            'currency' => 'MXN',
            'sources_used' => $count,
            'average_mxn' => round($avg, 2),
            'median_mxn' => round($median, 2),
            'min_mxn' => round($min, 2),
            'max_mxn' => round($max, 2),

            'recommended_mxn' => round($recommended, 2),
            'recommended_buy_mxn' => round($buy, 2),
            'recommended_sell_mxn' => round($sell, 2),

            'note' => 'Promedio simple de las fuentes disponibles (no incluye envíos/impuestos/condición).',
        ];
    }

    // FX helpers (internal)

    private function getFxRatesToMxn(): array
    {
        static $cached = null;
        if ($cached !== null) return $cached;

        $rows = FxRate::query()
            ->where('quote', 'MXN')
            ->whereIn('base', ['USD', 'EUR'])
            ->get(['base', 'rate', 'captured_at']);

        $cached = [
            'USD' => null,
            'EUR' => null,
            '_captured_at' => null,
        ];

        foreach ($rows as $r) {
            $cached[strtoupper($r->base)] = (float) $r->rate;
            if (!$cached['_captured_at'] || $r->captured_at?->gt($cached['_captured_at'])) {
                $cached['_captured_at'] = $r->captured_at;
            }
        }

        return $cached;
    }

    private function convertToMxn(?float $amount, ?string $currency): array
    {
        if ($amount === null || $currency === null) {
            return ['mxn' => null, 'rate' => null];
        }

        $currency = strtoupper($currency);

        if ($currency === 'MXN') {
            return ['mxn' => $amount, 'rate' => 1.0];
        }

        $rates = $this->getFxRatesToMxn();
        $rate = $rates[$currency] ?? null;

        if (!$rate) {
            return ['mxn' => null, 'rate' => null];
        }

        return ['mxn' => $amount * (float) $rate, 'rate' => (float) $rate];
    }
}
