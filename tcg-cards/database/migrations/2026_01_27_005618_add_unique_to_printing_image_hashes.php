<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('printing_image_hashes', function (Blueprint $table) {
            $table->unique(['game', 'algorithm', 'printing_id'], 'pih_game_alg_printing_unique');
        });
    }

    public function down(): void
    {
        Schema::table('printing_image_hashes', function (Blueprint $table) {
            $table->dropUnique('pih_game_alg_printing_unique');
        });
    }
};
