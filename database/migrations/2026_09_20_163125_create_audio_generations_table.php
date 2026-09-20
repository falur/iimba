<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Генерации аудио. Удалённая генерация остаётся в системе без файлов:
     * без записи нельзя разобрать спорное списание, поэтому удаление мягкое.
     *
     * Голос есть только у озвучки, а длительность — только у моделей,
     * которые её предлагают, поэтому обе колонки необязательны. Число
     * оплачиваемых знаков записывается при запуске: по нему считается
     * и удержание, и списание у моделей за тысячу знаков.
     */
    public function up(): void
    {
        Schema::create('audio_generations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('audio_model_id')->constrained('audio_models')->restrictOnDelete();
            $table->foreignId('audio_voice_id')->nullable()->constrained('audio_voices')->restrictOnDelete();
            $table->string('kind');
            $table->string('status');
            $table->text('prompt');
            $table->text('lyrics')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->unsignedInteger('prompt_characters');
            $table->unsignedBigInteger('held_amount');
            $table->unsignedSmallInteger('markup_percent');
            $table->unsignedBigInteger('provider_cost')->nullable();
            $table->unsignedBigInteger('provider_actual_cost')->nullable();
            $table->unsignedBigInteger('charged_amount')->nullable();
            $table->string('provider_request_id')->nullable();
            $table->string('failure_reason')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('reconciled_at')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['user_id', 'id']);
            $table->index('status');
            $table->index(['reconciled_at', 'finished_at']);
        });

        DB::statement(
            'ALTER TABLE audio_generations ADD CONSTRAINT audio_generations_duration_seconds_positive CHECK (duration_seconds IS NULL OR duration_seconds >= 1)'
        );

        DB::statement(
            'ALTER TABLE audio_generations ADD CONSTRAINT audio_generations_prompt_characters_non_negative CHECK (prompt_characters >= 0)'
        );

        DB::statement(
            'ALTER TABLE audio_generations ADD CONSTRAINT audio_generations_held_amount_non_negative CHECK (held_amount >= 0)'
        );

        DB::statement(
            'ALTER TABLE audio_generations ADD CONSTRAINT audio_generations_provider_cost_non_negative CHECK (provider_cost IS NULL OR provider_cost >= 0)'
        );

        DB::statement(
            'ALTER TABLE audio_generations ADD CONSTRAINT audio_generations_provider_actual_cost_non_negative CHECK (provider_actual_cost IS NULL OR provider_actual_cost >= 0)'
        );

        DB::statement(
            'ALTER TABLE audio_generations ADD CONSTRAINT audio_generations_charged_amount_non_negative CHECK (charged_amount IS NULL OR charged_amount >= 0)'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audio_generations');
    }
};
