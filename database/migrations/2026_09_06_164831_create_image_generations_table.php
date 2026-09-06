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
     * Генерации пользователя. Удалённая генерация остаётся в системе без файлов:
     * без записи нельзя разобрать спорное списание, поэтому удаление мягкое.
     */
    public function up(): void
    {
        Schema::create('image_generations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('image_model_id')->constrained('image_models')->restrictOnDelete();
            $table->string('mode');
            $table->string('status');
            $table->text('prompt');
            $table->json('parameters');
            $table->unsignedSmallInteger('images_count')->default(1);
            $table->unsignedBigInteger('held_amount');
            $table->unsignedBigInteger('provider_cost')->nullable();
            $table->unsignedBigInteger('charged_amount')->nullable();
            $table->string('provider_request_id')->nullable();
            $table->string('failure_reason')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['user_id', 'id']);
            $table->index('status');
        });

        DB::statement(
            'ALTER TABLE image_generations ADD CONSTRAINT image_generations_images_count_positive CHECK (images_count >= 1)'
        );

        DB::statement(
            'ALTER TABLE image_generations ADD CONSTRAINT image_generations_held_amount_non_negative CHECK (held_amount >= 0)'
        );

        DB::statement(
            'ALTER TABLE image_generations ADD CONSTRAINT image_generations_provider_cost_non_negative CHECK (provider_cost IS NULL OR provider_cost >= 0)'
        );

        DB::statement(
            'ALTER TABLE image_generations ADD CONSTRAINT image_generations_charged_amount_non_negative CHECK (charged_amount IS NULL OR charged_amount >= 0)'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('image_generations');
    }
};
