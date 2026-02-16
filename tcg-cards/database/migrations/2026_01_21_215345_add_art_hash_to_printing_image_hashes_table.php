<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('printing_image_hashes', function (Blueprint $table) {
            $table->string('phash_art', 16)->nullable()->index();
            $table->string('bucket1_art', 1)->nullable()->index();
            $table->string('bucket2_art', 2)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('printing_image_hashes', function (Blueprint $table) {
            $table->dropColumn(['phash_art','bucket1_art','bucket2_art']);
        });
    }
};
