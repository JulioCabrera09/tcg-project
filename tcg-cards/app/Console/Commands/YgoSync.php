<?php

namespace App\Console\Commands;

use App\Models\Card;
use App\Models\CardSet;
use App\Models\Printing;
use App\Models\PriceSource;
use App\Models\PriceSnapshot;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class YgoSync extends Command
{
    protected $signature = 'ygo:sync
        {--with-prices : Guarda snapshots usando card_prices / set_price (MVP)}
        {--dry-run : No escribe en BD, solo muestra conteos}
        {--chunk=200 : Tamaño de chunk para inserts}';

    protected $description = 'Sincroniza cartas Yu-Gi-Oh (cards, sets, printings) desde YGOPRODeck API';

    public function handle(): int
    {
        $this->info('Descargando data de YGOPRODeck...');

        // Endpoint oficial
        $response = Http::timeout(120)->get('https://db.ygoprodeck.com/api/v7/cardinfo.php');

        if (!$response->ok()) {
            $this->error('Error HTTP: ' . $response->status());
            $this->line($response->body());
            return self::FAILURE;
        }

        $payload = $response->json();
        $cards = $payload['data'] ?? [];

        if (empty($cards)) {
            $this->error('No se recibió "data" o viene vacío.');
            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $withPrices = (bool) $this->option('with-prices');
        $chunkSize = max(50, (int) $this->option('chunk'));

        if ($withPrices && !$dryRun) {
            $this->ensurePriceSourcesExist();
        }

        $this->info('Procesando ' . count($cards) . ' cartas...');

        $bar = $this->output->createProgressBar(count($cards));
        $bar->start();

        $created = [
            'cards' => 0,
            'sets' => 0,
            'printings' => 0,
            'price_snapshots' => 0,
        ];

        // Cache simple en memoria para no estar consultando sets por nombre todo el tiempo
        $setIdByName = CardSet::where('game', 'ygo')->pluck('id', 'name')->toArray();

        $printingRows = [];
        $printingUniqueKeys = []; // para conteo aproximado

        foreach ($cards as $c) {
            // Card base
            $cardName = $c['name'] ?? null;
            if (!$cardName) {
                $bar->advance();
                continue;
            }

            $cardData = [
                'game' => 'ygo',
                'passcode' => isset($c['id']) ? (string)$c['id'] : null,
                'name' => $cardName,
                'description' => $c['desc'] ?? null,
                'card_type' => $this->normalizeCardType($c['type'] ?? null),
                'race' => $c['race'] ?? null,
                'attribute' => $c['attribute'] ?? null,
                'level' => $c['level'] ?? null,
                'atk' => $c['atk'] ?? null,
                'def' => $c['def'] ?? null,
                'image_url' => $c['card_images'][0]['image_url'] ?? null,
                'image_url_small' => $c['card_images'][0]['image_url_small'] ?? null,
                'image_url_cropped' => $c['card_images'][0]['image_url_cropped'] ?? null,
                'updated_at' => now(),
                'created_at' => now(),
            ];

            if ($dryRun) {
                $created['cards']++;
            } else {
                Card::upsert([$cardData], ['game', 'name'], [
                    'description','card_type','race','attribute','level','atk','def',
                    'image_url','image_url_small','image_url_cropped',
                    'updated_at'
                ]);
            }

            $cardId = null;
            if (!$dryRun) {
                $cardId = Card::where('game', 'ygo')->where('name', $cardName)->value('id');
            }

            // Sets + printings
            $cardSets = $c['card_sets'] ?? [];
            foreach ($cardSets as $s) {
                $setName = $s['set_name'] ?? null;
                $setCode = $s['set_code'] ?? null;
                $rarity  = $s['set_rarity'] ?? null;

                if (!$setName || !$setCode) {
                    continue;
                }

                if (!isset($setIdByName[$setName])) {
                    if ($dryRun) {
                        $created['sets']++;
                        $setIdByName[$setName] = -1;
                    } else {
                        CardSet::upsert([[
                            'game' => 'ygo',
                            'name' => $setName,
                            'code' => null,
                            'release_date' => null,
                            'updated_at' => now(),
                            'created_at' => now(),
                        ]], ['game', 'name'], ['updated_at']);

                        $setIdByName[$setName] = CardSet::where('game', 'ygo')->where('name', $setName)->value('id');
                        $created['sets']++;
                    }
                }

                $setId = $setIdByName[$setName];

                // derivar lenguaje desde set_code (ej: BLRR-EN084 => EN)
                $language = $this->guessLanguageFromSetCode($setCode) ?? 'EN';

                $edition = null;

                $key = strtoupper($setCode) . '|' . $language . '|' . ($edition ?? '');
                $printingUniqueKeys[$key] = true;

                $printingRows[] = [
                    'game' => 'ygo',
                    'card_id' => $cardId,
                    'card_set_id' => $setId,
                    'set_code' => strtoupper($setCode),
                    'rarity' => $rarity,
                    'language' => $language,
                    'edition' => $edition,
                    'image_url' => $c['card_images'][0]['image_url'] ?? null,
                    'image_url_small' => $c['card_images'][0]['image_url_small'] ?? null,
                    'image_url_cropped' => $c['card_images'][0]['image_url_cropped'] ?? null,
                    'source_ids' => null,
                    'updated_at' => now(),
                    'created_at' => now(),
                ];

                if (count($printingRows) >= $chunkSize && !$dryRun) {
                    $this->flushPrintings($printingRows);
                    $printingRows = [];
                }

                if ($withPrices && !$dryRun) {
                    $created['price_snapshots'] += $this->storeMvpSnapshots($setCode, $c);
                }
            }

            $bar->advance();
        }

        // flush final
        if (!$dryRun && count($printingRows) > 0) {
            $this->flushPrintings($printingRows);
        }

        $bar->finish();
        $this->newLine(2);

        $created['printings'] = count($printingUniqueKeys);

        $this->info('Listo');
        $this->table(['Entidad', 'Conteo (aprox)'], [
            ['cards', $created['cards']],
            ['sets', $created['sets']],
            ['printings', $created['printings']],
            ['price_snapshots', $created['price_snapshots']],
        ]);

        $this->line('Nota: YGOPRODeck recomienda guardar la data localmente y no hotlinkear imágenes continuamente.');

        return self::SUCCESS;
    }

    private function flushPrintings(array $rows): void
    {
        $rows = array_values(array_filter($rows, fn($r) => !empty($r['card_id']) && !empty($r['card_set_id'])));

        if (empty($rows)) {
            return;
        }

        Printing::upsert(
            $rows,
            ['set_code', 'language', 'edition'],
            ['card_id','card_set_id','rarity','image_url','image_url_small','image_url_cropped','source_ids','updated_at']
        );

    }

    private function normalizeCardType(?string $type): ?string
    {
        if (!$type) return null;

        $t = strtolower($type);

        if (str_contains($t, 'spell')) return 'Spell';
        if (str_contains($t, 'trap'))  return 'Trap';

        return 'Monster';
    }

    private function guessLanguageFromSetCode(string $setCode): ?string
    {
        // Ejemplos: BLRR-EN084, DUDE-EN019
        // Captura el bloque de 2 letras justo después del guion cuando existe.
        if (preg_match('/^[A-Z0-9]+-([A-Z]{2})\d+$/', strtoupper($setCode), $m)) {
            return $m[1];
        }
        return null;
    }

    private function ensurePriceSourcesExist(): void
    {
        // Basado en card_prices que la API devuelve: cardmarket, tcgplayer, ebay, amazon, etc.
        $sources = [
            ['key' => 'ygoprodeck_set_price', 'name' => 'YGOPRODeck (set_price)', 'currency' => 'USD'],
            ['key' => 'ygoprodeck_cardmarket', 'name' => 'YGOPRODeck Cardmarket', 'currency' => 'EUR'],
            ['key' => 'ygoprodeck_tcgplayer', 'name' => 'YGOPRODeck TCGplayer', 'currency' => 'USD'],
            ['key' => 'ygoprodeck_ebay', 'name' => 'YGOPRODeck eBay', 'currency' => 'USD'],
            ['key' => 'ygoprodeck_amazon', 'name' => 'YGOPRODeck Amazon', 'currency' => 'USD'],
            ['key' => 'ygoprodeck_coolstuffinc', 'name' => 'YGOPRODeck CoolStuffInc', 'currency' => 'USD'],
        ];

        foreach ($sources as $s) {
            PriceSource::firstOrCreate(
                ['key' => $s['key']],
                ['name' => $s['name'], 'currency' => $s['currency'], 'enabled' => true]
            );
        }
    }

    private function storeMvpSnapshots(string $setCode, array $cardPayload): int
    {
        // Para poder guardar por printing_id, necesitamos resolver el printing por set_code (EN por default)
        $printing = Printing::where('game','ygo')->where('set_code', strtoupper($setCode))->first();
        if (!$printing) return 0;

        $count = 0;
        $now = now();

        // 1) set_price (por set/printing)
        $setPrice = null;
        foreach (($cardPayload['card_sets'] ?? []) as $s) {
            if (strtoupper($s['set_code'] ?? '') === strtoupper($setCode)) {
                $setPrice = $s['set_price'] ?? null;
                break;
            }
        }
        if ($setPrice !== null && is_numeric($setPrice)) {
            $src = PriceSource::where('key', 'ygoprodeck_set_price')->value('id');
            PriceSnapshot::create([
                'printing_id' => $printing->id,
                'price_source_id' => $src,
                'price' => (float) $setPrice,
                'currency' => 'USD',
                'captured_at' => $now,
            ]);
            $count++;
        }

        // 2) card_prices
        $prices = $cardPayload['card_prices'][0] ?? null;
        if (is_array($prices)) {
            $map = [
                'cardmarket_price' => ['key' => 'ygoprodeck_cardmarket', 'currency' => 'EUR'],
                'tcgplayer_price'  => ['key' => 'ygoprodeck_tcgplayer', 'currency' => 'USD'],
                'ebay_price'       => ['key' => 'ygoprodeck_ebay', 'currency' => 'USD'],
                'amazon_price'     => ['key' => 'ygoprodeck_amazon', 'currency' => 'USD'],
                'coolstuffinc_price' => ['key' => 'ygoprodeck_coolstuffinc', 'currency' => 'USD'],
            ];

            foreach ($map as $field => $meta) {
                $v = $prices[$field] ?? null;
                if ($v !== null && is_numeric($v)) {
                    $srcId = PriceSource::where('key', $meta['key'])->value('id');
                    PriceSnapshot::create([
                        'printing_id' => $printing->id,
                        'price_source_id' => $srcId,
                        'price' => (float) $v,
                        'currency' => $meta['currency'],
                        'captured_at' => $now,
                    ]);
                    $count++;
                }
            }
        }

        return $count;
    }
}
