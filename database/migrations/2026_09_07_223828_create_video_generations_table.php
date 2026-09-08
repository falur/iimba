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
     * Генерации видео. Удалённая генерация остаётся в системе без файлов:
     * без записи нельзя разобрать спорное списание, поэтому удаление мягкое.
     */
    public function up(): void
    {
        Schema::create('video_generations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('video_model_id')->constrained('video_models')->restrictOnDelete();
            $table->string('mode');
            $table->string('status');
            $table->text('prompt');
            $table->json('parameters');
            $table->unsignedInteger('duration_seconds');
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
            'ALTER TABLE video_generations ADD CONSTRAINT video_generations_duration_seconds_positive CHECK (duration_seconds >= 1)'
        );

        DB::statement(
            'ALTER TABLE video_generations ADD CONSTRAINT video_generations_held_amount_non_negative CHECK (held_amount >= 0)'
        );

        DB::statement(
            'ALTER TABLE video_generations ADD CONSTRAINT video_generations_provider_cost_non_negative CHECK (provider_cost IS NULL OR provider_cost >= 0)'
        );

        DB::statement(
            'ALTER TABLE video_generations ADD CONSTRAINT video_generations_provider_actual_cost_non_negative CHECK (provider_actual_cost IS NULL OR provider_actual_cost >= 0)'
        );

        DB::statement(
            'ALTER TABLE video_generations ADD CONSTRAINT video_generations_charged_amount_non_negative CHECK (charged_amount IS NULL OR charged_amount >= 0)'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('video_generations');
    }
};
