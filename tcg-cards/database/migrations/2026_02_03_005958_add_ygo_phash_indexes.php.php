<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('printing_image_hashes', function (Blueprint $table) {

            // Índice principal por juego + algoritmo
            $table->index(
                ['game', 'algorithm'],
                'pih_game_algorithm_idx'
            );

            // Buckets para reducir espacio de búsqueda
            $table->index(
                ['game', 'bucket1_art'],
                'pih_game_bucket1_art_idx'
            );

            $table->index(
                ['game', 'bucket2_art'],
                'pih_game_bucket2_art_idx'
            );

            // Seguridad: solo hashes de arte
            $table->index(
                ['game', 'phash_art'],
                'pih_game_phash_art_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::table('printing_image_hashes', function (Blueprint $table) {
            $table->dropIndex('pih_game_algorithm_idx');
            $table->dropIndex('pih_game_bucket1_art_idx');
            $table->dropIndex('pih_game_bucket2_art_idx');
            $table->dropIndex('pih_game_phash_art_idx');
        });
    }
};
