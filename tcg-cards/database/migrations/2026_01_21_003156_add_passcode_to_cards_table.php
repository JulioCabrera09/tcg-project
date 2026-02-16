<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('cards', 'passcode')) {
            Schema::table('cards', function (Blueprint $table) {
                $table->string('passcode', 20)->nullable()->after('game');
            });
        }

        // Index seguro en Postgres
        try { \DB::statement('CREATE INDEX IF NOT EXISTS cards_game_passcode_idx ON cards (game, passcode)'); } catch (\Throwable $e) {}
    }

    public function down(): void
    {
        try { \DB::statement('DROP INDEX IF EXISTS cards_game_passcode_idx'); } catch (\Throwable $e) {}
        // No quitamos la columna en down por seguridad.
    }
};
