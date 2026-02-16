<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('printings', function (Blueprint $table) {
            $table->text('image_url_small')->nullable()->after('image_url');
            $table->text('image_url_cropped')->nullable()->after('image_url_small');

            // Index opcional (no obligatorio)
            // $table->index(['game']);
        });
    }

    public function down(): void
    {
        Schema::table('printings', function (Blueprint $table) {
            $table->dropColumn(['image_url_small', 'image_url_cropped']);
        });
    }
};
