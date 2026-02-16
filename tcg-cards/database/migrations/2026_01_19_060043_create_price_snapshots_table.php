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
        Schema::create('price_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('printing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('price_source_id')->constrained()->cascadeOnDelete();

            $table->decimal('price', 10, 2)->nullable(); // null si no se encontró
            $table->string('currency', 3)->default('USD');

            // opcionales: low/mid/high, condition, foil...
            $table->decimal('low', 10, 2)->nullable();
            $table->decimal('mid', 10, 2)->nullable();
            $table->decimal('high', 10, 2)->nullable();

            $table->timestamp('captured_at')->index();
            $table->timestamps();

            $table->index(['printing_id', 'price_source_id', 'captured_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('price_snapshots');
    }
};
