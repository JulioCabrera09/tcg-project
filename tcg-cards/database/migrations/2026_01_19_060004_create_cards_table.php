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
        Schema::create('cards', function (Blueprint $table) {
            $table->id();
            $table->string('game')->index(); // 'ygo', 'pokemon', 'mtg', etc.
            $table->string('name')->index();
            $table->text('description')->nullable();

            // Campos opcionales (YGO)
            $table->string('card_type')->nullable(); // Monster/Spell/Trap
            $table->string('race')->nullable();      // Dragon, Warrior, etc.
            $table->string('attribute')->nullable(); // LIGHT/DARK...
            $table->unsignedSmallInteger('level')->nullable();
            $table->integer('atk')->nullable();
            $table->integer('def')->nullable();

            $table->string('image_url')->nullable(); // rápido para MVP
            $table->timestamps();

            $table->unique(['game', 'name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cards');
    }
};
