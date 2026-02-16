<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('printings', function (Blueprint $table) {
            // Para multi-TCG: ygo, pokemon, mtg, etc.
            // Lo ponemos con default 'ygo' para no romper inserts actuales.
            $table->string('game', 10)->default('ygo')->after('id');

            // Índices útiles
            $table->index('game');
            $table->index(['game', 'set_code']);
        });

        // Backfill extra por si tu Postgres no aplica default a filas existentes en tu versión/config
        DB::table('printings')->whereNull('game')->update(['game' => 'ygo']);
    }

    public function down(): void
    {
        Schema::table('printings', function (Blueprint $table) {
            $table->dropIndex(['game']);
            $table->dropIndex(['game', 'set_code']);
            $table->dropColumn('game');
        });
    }
};
