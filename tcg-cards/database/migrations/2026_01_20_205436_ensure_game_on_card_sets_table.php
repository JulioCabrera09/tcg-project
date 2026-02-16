<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Agregar columna solo si no existe
        if (!Schema::hasColumn('card_sets', 'game')) {
            Schema::table('card_sets', function (Blueprint $table) {
                $table->string('game', 10)->default('ygo')->after('id');
            });

            // Backfill por si acaso
            \DB::table('card_sets')->whereNull('game')->update(['game' => 'ygo']);
        }

        // Índices seguros (Postgres)
        try { \DB::statement('CREATE INDEX IF NOT EXISTS card_sets_game_index ON card_sets (game)'); } catch (\Throwable $e) {}
        try { \DB::statement('CREATE INDEX IF NOT EXISTS card_sets_game_name_index ON card_sets (game, name)'); } catch (\Throwable $e) {}
    }

    public function down(): void
    {
        try { \DB::statement('DROP INDEX IF EXISTS card_sets_game_index'); } catch (\Throwable $e) {}
        try { \DB::statement('DROP INDEX IF EXISTS card_sets_game_name_index'); } catch (\Throwable $e) {}

        // No quitamos la columna en down para no romper datos si ya existía antes
        // (si quieres, lo hacemos pero es más riesgoso)
    }
};
