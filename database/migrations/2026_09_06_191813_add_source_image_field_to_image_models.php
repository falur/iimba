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
     * Модели изменения принимают исходное изображение по-разному: одни полем
     * `image_url`, другие списком `image_urls`. Форма поля читается из схемы
     * входа модели и хранится в каталоге.
     */
    public function up(): void
    {
        Schema::table('image_models', function (Blueprint $table): void {
            $table->string('source_image_field')->nullable();
        });
    }
};
