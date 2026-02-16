<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('cards', function (Blueprint $table) {
            // Si ya existen, Postgres fallará al crear índice.
            // Lo hacemos “a mano” con try/catch mediante DB::statement más abajo.
        });

        // Crear índices de forma segura
        try { \DB::statement('CREATE INDEX IF NOT EXISTS cards_game_index ON cards (game)'); } catch (\Throwable $e) {}
        try { \DB::statement('CREATE INDEX IF NOT EXISTS cards_game_name_index ON cards (game, name)'); } catch (\Throwable $e) {}
    }

    public function down(): void
    {
        try { \DB::statement('DROP INDEX IF EXISTS cards_game_index'); } catch (\Throwable $e) {}
        try { \DB::statement('DROP INDEX IF EXISTS cards_game_name_index'); } catch (\Throwable $e) {}
    }
};
