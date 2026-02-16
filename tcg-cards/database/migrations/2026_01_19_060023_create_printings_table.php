<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('printings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('card_id')->constrained()->cascadeOnDelete();
            $table->foreignId('card_set_id')->constrained('card_sets')->cascadeOnDelete();

            $table->string('set_code')->index();     // MAGO-EN001
            $table->string('rarity')->nullable()->index(); // Secret Rare, Ultra, etc.
            $table->string('language')->default('EN')->index();
            $table->string('edition')->nullable()->index(); // 1st, Unlimited, etc.
            $table->string('image_url')->nullable();

            // mapping por fuente (muy útil para precios)
            $table->json('source_ids')->nullable(); // { "tcgplayer": 12345, "cardmarket": 6789 }

            $table->timestamps();

            $table->unique(['set_code', 'language', 'edition']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('printings');
    }
};
