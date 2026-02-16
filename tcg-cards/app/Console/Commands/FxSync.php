<?php

namespace App\Console\Commands;

use App\Models\FxRate;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class FxSync extends Command
{
    protected $signature = 'fx:sync {--dry-run}';
    protected $description = 'Actualiza tipo de cambio USD/EUR a MXN (Frankfurter)';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $now = now();

        foreach (['USD', 'EUR'] as $base) {
            $res = Http::timeout(20)->get('https://api.frankfurter.dev/v1/latest', [
                'base' => $base,
                'symbols' => 'MXN',
            ]);

            if (! $res->ok()) {
                $this->error("HTTP {$res->status()} al obtener {$base}->MXN");
                $this->line($res->body());
                continue;
            }

            $json = $res->json();
            $rate = data_get($json, 'rates.MXN');

            if (!is_numeric($rate)) {
                $this->error("Respuesta inválida para {$base}->MXN");
                $this->line(json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
                continue;
            }

            $rate = (float) $rate;

            if ($dry) {
                $this->info("{$base}->MXN = {$rate}");
                continue;
            }

            FxRate::updateOrCreate(
                ['base' => $base, 'quote' => 'MXN'],
                ['rate' => $rate, 'captured_at' => $now]
            );

            $this->info("Actualizado {$base}->MXN = {$rate}");
        }

        return self::SUCCESS;
    }
}
