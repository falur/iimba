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
     * Проект редактора изображений — сохранённая работа пользователя: имя
     * и документ сцены. Документ для приложения непрозрачен, разбирает его
     * только пакет редактора, поэтому колонка объявлена `jsonb`: её тип
     * и гарантирует, что в базу попал разбираемый JSON.
     *
     * Индекс по паре «владелец и дата изменения» обслуживает оба чтения
     * списка: страницу проектов свежими сверху и самый свежий проект,
     * который открывается при входе в редактор.
     */
    public function up(): void
    {
        Schema::create('image_editor_projects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->jsonb('document');
            $table->timestamps();

            $table->index(['user_id', 'updated_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('image_editor_projects');
    }
};
