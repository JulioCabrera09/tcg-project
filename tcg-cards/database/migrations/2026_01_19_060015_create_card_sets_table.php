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
        Schema::create('card_sets', function (Blueprint $table) {
            $table->id();
            $table->string('game')->index();
            $table->string('name')->index(); // "Magnificent Mavens"
            $table->string('code')->nullable()->index(); // opcional (si existe)
            $table->date('release_date')->nullable();
            $table->timestamps();

            $table->unique(['game', 'name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('card_sets');
    }
};
