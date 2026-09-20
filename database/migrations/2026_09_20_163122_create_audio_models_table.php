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
     * Каталог аудио-моделей. Одна запись — один эндпоинт провайдера. Вид —
     * озвучка, музыка или эффекты — свойство записи: категория провайдера
     * эти виды не различает.
     *
     * Имена полей провайдера хранятся колонками, а не выводятся по виду:
     * основной текст у разных моделей называется `text`, `prompt`,
     * `text_prompt` или `tags`, поле голоса бывает вложенным, а длительность
     * приходит то в секундах, то в миллисекундах. Границы длительности
     * приведены к целым секундам: внутри приложения она считается только ими.
     */
    public function up(): void
    {
        Schema::create('audio_models', function (Blueprint $table): void {
            $table->id();
            $table->string('provider');
            $table->string('model_code');
            $table->string('kind');
            $table->string('provider_name');
            $table->text('provider_description')->nullable();
            $table->string('provider_status');
            $table->boolean('is_listed')->default(true);
            $table->boolean('is_active')->default(false);
            $table->unsignedSmallInteger('markup_percent')->nullable();
            $table->string('name')->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->json('price_rule')->nullable();
            $table->string('provider_billing_unit')->nullable();
            $table->unsignedBigInteger('provider_unit_price')->nullable();
            $table->string('prompt_field');
            $table->string('lyrics_field')->nullable();
            $table->string('voice_field')->nullable();
            $table->string('duration_field')->nullable();
            $table->string('duration_unit')->nullable();
            $table->unsignedInteger('duration_min')->nullable();
            $table->unsignedInteger('duration_max')->nullable();
            $table->unsignedInteger('max_prompt_characters')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'model_code']);
        });

        DB::statement(
            'ALTER TABLE audio_models ADD CONSTRAINT audio_models_markup_percent_non_negative CHECK (markup_percent IS NULL OR markup_percent >= 0)'
        );

        DB::statement(
            'ALTER TABLE audio_models ADD CONSTRAINT audio_models_sort_order_non_negative CHECK (sort_order >= 0)'
        );

        DB::statement(
            'ALTER TABLE audio_models ADD CONSTRAINT audio_models_unit_price_non_negative CHECK (provider_unit_price IS NULL OR provider_unit_price >= 0)'
        );

        DB::statement(
            'ALTER TABLE audio_models ADD CONSTRAINT audio_models_duration_min_positive CHECK (duration_min IS NULL OR duration_min >= 1)'
        );

        DB::statement(
            'ALTER TABLE audio_models ADD CONSTRAINT audio_models_duration_range_ordered CHECK (duration_min IS NULL OR duration_max IS NULL OR duration_max >= duration_min)'
        );

        DB::statement(
            'ALTER TABLE audio_models ADD CONSTRAINT audio_models_max_prompt_characters_positive CHECK (max_prompt_characters IS NULL OR max_prompt_characters >= 1)'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audio_models');
    }
};
