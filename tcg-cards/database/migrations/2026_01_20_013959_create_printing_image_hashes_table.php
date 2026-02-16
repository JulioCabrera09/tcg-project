<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('printing_image_hashes', function (Blueprint $table) {
            $table->id();

            $table->foreignId('printing_id')
                ->constrained('printings')
                ->cascadeOnDelete()
                ->unique();

            // Hash perceptual (pHash) típico: 64 bits => 16 hex chars
            $table->char('phash', 16)->index();

            // Para debug/soporte
            $table->string('algorithm')->default('phash');
            $table->string('image_url')->nullable();

            $table->timestamp('computed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('printing_image_hashes');
    }
};
