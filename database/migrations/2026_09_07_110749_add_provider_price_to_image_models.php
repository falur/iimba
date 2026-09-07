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
     * Цена за единицу тарификации принадлежит провайдеру: он публикует её
     * машиночитаемо, и синхронизация складывает её сюда рядом с формулой
     * количества единиц. Название единицы хранится строкой провайдера:
     * их набор он меняет сам, а неизвестное значение синхронизацию ронять
     * не должно. Цена — в тысячных долях копейки.
     */
    public function up(): void
    {
        Schema::table('image_models', function (Blueprint $table): void {
            $table->string('provider_billing_unit')->nullable();
            $table->bigInteger('provider_unit_price')->nullable();
        });

        DB::statement(
            'ALTER TABLE image_models ADD CONSTRAINT image_models_provider_unit_price_non_negative CHECK (provider_unit_price IS NULL OR provider_unit_price >= 0)'
        );
    }
};
