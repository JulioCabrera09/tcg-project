<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('fx_rates', function (Blueprint $table) {
            $table->id();
            $table->string('base', 3);      // USD, EUR
            $table->string('quote', 3);     // MXN
            $table->decimal('rate', 18, 8); // ej 17.23500000
            $table->timestamp('captured_at');
            $table->timestamps();

            $table->unique(['base', 'quote']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fx_rates');
    }
};
