<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Одной цены за единицу мало: провайдер тарифицирует моделями со ступенями
     * по площади, множителями по значению параметра, отдельной ценой первой
     * единицы и учётом входных изображений. Всё это описывает правило расчёта,
     * которое приходит из настройки приложения.
     */
    public function up(): void
    {
        Schema::table('image_models', function (Blueprint $table): void {
            $table->json('price_rule')->nullable();
        });

        Schema::table('image_models', function (Blueprint $table): void {
            $table->dropColumn(['billing_unit', 'unit_price']);
        });
    }
};
