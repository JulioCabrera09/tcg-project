<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ygo_art_duplicates', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('card_id');
            $table->unsignedBigInteger('duplicate_card_id');

            $table->unsignedTinyInteger('distance'); // distancia hamming
            $table->timestamps();

            $table->unique(['card_id', 'duplicate_card_id']);

            $table->index('card_id');
            $table->index('duplicate_card_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ygo_art_duplicates');
    }
};
