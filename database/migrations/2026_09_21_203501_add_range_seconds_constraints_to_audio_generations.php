<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Последний рубеж для пары чисел операции: объявление `unsignedInteger`
     * в PostgreSQL ничего не ограничивает — колонка создаётся обычным
     * `integer`, — поэтому неотрицательность обеих колонок закрывается
     * ограничением базы, как у остальных счётных колонок таблицы.
     */
    public function up(): void
    {
        DB::statement(
            'ALTER TABLE audio_generations ADD CONSTRAINT audio_generations_range_start_seconds_non_negative CHECK (range_start_seconds IS NULL OR range_start_seconds >= 0)'
        );

        DB::statement(
            'ALTER TABLE audio_generations ADD CONSTRAINT audio_generations_range_end_seconds_non_negative CHECK (range_end_seconds IS NULL OR range_end_seconds >= 0)'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE audio_generations DROP CONSTRAINT IF EXISTS audio_generations_range_start_seconds_non_negative');
        DB::statement('ALTER TABLE audio_generations DROP CONSTRAINT IF EXISTS audio_generations_range_end_seconds_non_negative');
    }
};
