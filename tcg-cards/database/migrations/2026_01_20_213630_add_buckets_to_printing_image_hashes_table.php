<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('printing_image_hashes', function (Blueprint $table) {
            if (!Schema::hasColumn('printing_image_hashes', 'game')) {
                $table->string('game', 10)->default('ygo')->after('printing_id');
            }
            if (!Schema::hasColumn('printing_image_hashes', 'bucket1')) {
                $table->char('bucket1', 1)->nullable()->after('phash');
            }
            if (!Schema::hasColumn('printing_image_hashes', 'bucket2')) {
                $table->char('bucket2', 2)->nullable()->after('bucket1');
            }
        });

        // Backfill game desde printings (Postgres)
        try {
            \DB::statement("
                UPDATE printing_image_hashes h
                SET game = p.game
                FROM printings p
                WHERE p.id = h.printing_id
            ");
        } catch (\Throwable $e) {}

        // Backfill buckets desde phash
        try { \DB::statement("UPDATE printing_image_hashes SET bucket1 = SUBSTRING(phash FROM 1 FOR 1) WHERE bucket1 IS NULL"); } catch (\Throwable $e) {}
        try { \DB::statement("UPDATE printing_image_hashes SET bucket2 = SUBSTRING(phash FROM 1 FOR 2) WHERE bucket2 IS NULL"); } catch (\Throwable $e) {}

        // Índices (Postgres)
        try { \DB::statement("CREATE INDEX IF NOT EXISTS printing_image_hashes_game_bucket2_idx ON printing_image_hashes (game, bucket2)"); } catch (\Throwable $e) {}
        try { \DB::statement("CREATE INDEX IF NOT EXISTS printing_image_hashes_game_bucket1_idx ON printing_image_hashes (game, bucket1)"); } catch (\Throwable $e) {}
        try { \DB::statement("CREATE INDEX IF NOT EXISTS printing_image_hashes_game_idx ON printing_image_hashes (game)"); } catch (\Throwable $e) {}
    }

    public function down(): void
    {
        try { \DB::statement("DROP INDEX IF EXISTS printing_image_hashes_game_bucket2_idx"); } catch (\Throwable $e) {}
        try { \DB::statement("DROP INDEX IF EXISTS printing_image_hashes_game_bucket1_idx"); } catch (\Throwable $e) {}
        try { \DB::statement("DROP INDEX IF EXISTS printing_image_hashes_game_idx"); } catch (\Throwable $e) {}

        // No removemos columnas en down para evitar romper si ya existían o se usan en prod.
    }
};
