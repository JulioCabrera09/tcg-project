<?php

namespace App\Console\Commands;

use App\Models\Printing;
use App\Models\PriceSnapshot;
use App\Models\PriceSource;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class YgoUpdatePrices extends Command
{
    protected $signature = 'ygo:update-prices
        {--limit=5000 : Numero maximo de printings a actualizar por corrida}
        {--dry-run : No escribe en BD}';

    protected $description = 'Actualiza snapshots de precios usando YGOPRODeck (card_prices + set_price)';

    public function handle(): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $dryRun = (bool) $this->option('dry-run');

        $this->info("Descargando YGOPRODeck cardinfo (puede tardar)...");
        $resp = Http::timeout(180)->get('https://db.ygoprodeck.com/api/v7/cardinfo.php');

        if (!$resp->ok()) {
            $this->error('Error HTTP: ' . $resp->status());
            return self::FAILURE;
        }

        $data = $resp->json('data') ?? [];
        if (!$data) {
            $this->error('Respuesta sin data');
            return self::FAILURE;
        }

        // Armamos un mapa: set_code => [set_price, card_prices...]
        $map = [];
        foreach ($data as $card) {
            $cardPrices = $card['card_prices'][0] ?? null;
            foreach (($card['card_sets'] ?? []) as $s) {
                $setCode = strtoupper($s['set_code'] ?? '');
                if (!$setCode) continue;

                $map[$setCode] = [
                    'set_price' => $s['set_price'] ?? null,
                    'card_prices' => $cardPrices,
                ];
            }
        }

        $this->info("Mapa construido: " . count($map) . " set_codes");

        $printingIds = PriceSnapshot::query()
            ->select('printing_id')
            ->groupBy('printing_id')
            ->orderByRaw('MAX(captured_at) DESC')
            ->limit($limit)
            ->pluck('printing_id');

        $printings = Printing::whereIn('id', $printingIds)->get();

        if ($printings->isEmpty()) {
            $this->warn("No hay printings con snapshots para actualizar.");
            return self::SUCCESS;
        }

        $sourceIds = $this->getSourceIds();

        $now = now();
        $created = 0;

        $bar = $this->output->createProgressBar($printings->count());
        $bar->start();

        foreach ($printings as $p) {
            $setCode = strtoupper($p->set_code);
            $payload = $map[$setCode] ?? null;

            if (!$payload) {
                $bar->advance();
                continue;
            }

            // set_price (USD)
            $setPrice = $payload['set_price'];
            if (is_numeric($setPrice)) {
                $created += $this->insertSnapshot($dryRun, $p->id, $sourceIds['ygoprodeck_set_price'], (float) $setPrice, 'USD', $now);
            }

            // card_prices
            $prices = $payload['card_prices'];
            if (is_array($prices)) {
                $created += $this->maybeInsert($dryRun, $p->id, $sourceIds['ygoprodeck_cardmarket'], $prices['cardmarket_price'] ?? null, 'EUR', $now);
                $created += $this->maybeInsert($dryRun, $p->id, $sourceIds['ygoprodeck_tcgplayer'],  $prices['tcgplayer_price'] ?? null, 'USD', $now);
                $created += $this->maybeInsert($dryRun, $p->id, $sourceIds['ygoprodeck_ebay'],      $prices['ebay_price'] ?? null, 'USD', $now);
                $created += $this->maybeInsert($dryRun, $p->id, $sourceIds['ygoprodeck_amazon'],    $prices['amazon_price'] ?? null, 'USD', $now);
                $created += $this->maybeInsert($dryRun, $p->id, $sourceIds['ygoprodeck_coolstuffinc'], $prices['coolstuffinc_price'] ?? null, 'USD', $now);
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        $this->info("Listo, snapshots nuevos: {$created}");

        return self::SUCCESS;
    }

    private function getSourceIds(): array
    {
        $keys = [
            'ygoprodeck_set_price',
            'ygoprodeck_cardmarket',
            'ygoprodeck_tcgplayer',
            'ygoprodeck_ebay',
            'ygoprodeck_amazon',
            'ygoprodeck_coolstuffinc',
        ];

        $rows = PriceSource::whereIn('key', $keys)->get()->keyBy('key');

        return [
            'ygoprodeck_set_price' => $rows['ygoprodeck_set_price']->id,
            'ygoprodeck_cardmarket' => $rows['ygoprodeck_cardmarket']->id,
            'ygoprodeck_tcgplayer' => $rows['ygoprodeck_tcgplayer']->id,
            'ygoprodeck_ebay' => $rows['ygoprodeck_ebay']->id,
            'ygoprodeck_amazon' => $rows['ygoprodeck_amazon']->id,
            'ygoprodeck_coolstuffinc' => $rows['ygoprodeck_coolstuffinc']->id,
        ];
    }

    private function maybeInsert(bool $dryRun, int $printingId, int $sourceId, $value, string $currency, $now): int
    {
        if ($value === null || $value === '' || !is_numeric($value)) return 0;
        return $this->insertSnapshot($dryRun, $printingId, $sourceId, (float) $value, $currency, $now);
    }

    private function insertSnapshot(bool $dryRun, int $printingId, int $sourceId, float $price, string $currency, $now): int
    {
        if ($dryRun) return 1;

        PriceSnapshot::create([
            'printing_id' => $printingId,
            'price_source_id' => $sourceId,
            'price' => $price,
            'currency' => $currency,
            'captured_at' => $now,
        ]);

        return 1;
    }
}
