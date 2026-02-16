<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ygo_art_duplicates', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('printing_id');
            $table->unsignedBigInteger('duplicate_printing_id');

            $table->unsignedTinyInteger('distance');
            $table->timestamps();

            $table->unique(['printing_id', 'duplicate_printing_id']);

            $table->index('printing_id');
            $table->index('duplicate_printing_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ygo_art_duplicates');
    }
};
