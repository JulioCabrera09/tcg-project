<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Card;
use App\Models\CardTranslation;
use Illuminate\Support\Facades\Http;

class YgoImportSpanishTexts extends Command
{
    protected $signature = 'ygo:import-spanish
        {--only-missings : Solo cartas sin traducción en español}';

    protected $description = 'Importa nombre y efecto en español desde Konami DB';

    public function handle(): int
    {
        $onlyMissings = (bool) $this->option('only-missings');

        $query = Card::where('game', 'ygo');

        if ($onlyMissings) {
            $query->whereDoesntHave('translations', function ($q) {
                $q->where('language', 'es');
            });
        }

        $cards = $query->get();
        $total = $cards->count();

        if ($total === 0) {
            $this->info('No hay cartas pendientes para importar.');
            return Command::SUCCESS;
        }

        $this->info("Importando textos en español ({$total} cartas)...");
        $bar = $this->output->createProgressBar($total);
        $bar->start();

        foreach ($cards as $card) {
            try {
                $url = "https://www.db.yugioh-card.com/yugiohdb/card_search.action"
                     . "?ope=2&cid={$card->konami_id}&request_locale=es";

                $response = Http::timeout(15)->get($url);

                if (!$response->successful()) {
                    $bar->advance();
                    continue;
                }

                $html = $response->body();

                $dom = new \DOMDocument();
                @$dom->loadHTML($html);
                $xpath = new \DOMXPath($dom);

                $name = trim($xpath->evaluate('string(//span[@class="card_name"])'));
                $effect = trim($xpath->evaluate('string(//div[@class="item_box_text"])'));

                if (!$name) {
                    $bar->advance();
                    continue;
                }

                CardTranslation::updateOrCreate(
                    [
                        'card_id' => $card->id,
                        'language' => 'es',
                    ],
                    [
                        'name' => $name,
                        'effect' => $effect,
                    ]
                );

            } catch (\Throwable $e) {
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->info('Importación de textos en español finalizada.');

        return Command::SUCCESS;
    }
}
