<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void
    {
        try {
            \DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS printings_game_setcode_lang_edition_uq ON printings (game, set_code, language, edition)');
        } catch (\Throwable $e) {}
    }

    public function down(): void
    {
        try {
            \DB::statement('DROP INDEX IF EXISTS printings_game_setcode_lang_edition_uq');
        } catch (\Throwable $e) {}
    }
};
