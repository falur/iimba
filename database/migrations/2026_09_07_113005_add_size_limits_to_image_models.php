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
     * Ограничения размера результата модель объявляет расширением своей схемы
     * входа: наименьшая и наибольшая площадь, границы сторон и их кратность.
     * Объявляет их не каждая модель, поэтому колонка необязательная: её
     * отсутствие признаком неподдерживаемой модели не является.
     */
    public function up(): void
    {
        Schema::table('image_models', function (Blueprint $table): void {
            $table->json('size_limits')->nullable();
        });
    }
};
