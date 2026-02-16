<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('printing_image_hashes', function (Blueprint $table) {
            // AJUSTA estas columnas si tu upsert usa otra combinación
            $table->unique(['game', 'printing_id', 'algorithm'], 'pih_game_printing_algorithm_unique');
        });
    }

    public function down(): void
    {
        Schema::table('printing_image_hashes', function (Blueprint $table) {
            $table->dropUnique('pih_game_printing_algorithm_unique');
        });
    }
};
