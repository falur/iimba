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
     * Каталог моделей видео. Одна запись — один эндпоинт провайдера, поэтому
     * режимы создания по тексту, оживления изображения и изменения видео дают
     * разные записи со своими ценами и параметрами.
     */
    public function up(): void
    {
        Schema::create('video_models', function (Blueprint $table): void {
            $table->id();
            $table->string('provider');
            $table->string('model_code');
            $table->string('mode');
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
            $table->string('source_file_field')->nullable();
            $table->json('parameters');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'model_code']);
        });

        DB::statement(
            'ALTER TABLE video_models ADD CONSTRAINT video_models_markup_percent_non_negative CHECK (markup_percent IS NULL OR markup_percent >= 0)'
        );

        DB::statement(
            'ALTER TABLE video_models ADD CONSTRAINT video_models_sort_order_non_negative CHECK (sort_order >= 0)'
        );

        DB::statement(
            'ALTER TABLE video_models ADD CONSTRAINT video_models_unit_price_non_negative CHECK (provider_unit_price IS NULL OR provider_unit_price >= 0)'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('video_models');
    }
};
