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
     * Изменение готовой записи. Операции продления и достройки нужна пара
     * чисел: у одних моделей это «сколько секунд достроить до начала
     * и после конца», у других — «с какой по какую секунду переделать».
     * Числа те же, смысл разный, и объявляет его запись каталога: имена
     * полей схема входа называет у каждой модели по-своему, а у части
     * моделей поле вложено в объект и путь к нему идёт через точку.
     *
     * Значения пары хранятся в самой генерации: задача запуска берёт запрос
     * из записи и может быть поставлена заново сторожем, а запрос без них
     * дал бы другой результат. Порядок чисел базой не проверяется: у участка
     * конец позже начала, а достройка до и после друг с другом не связана,
     * и различает эти случаи только форма, объявленная моделью.
     *
     * Обязательность текста — тоже свойство записи каталога: у части моделей
     * поле подсказки объявлено со своим значением по умолчанию, и запрос
     * без текста вернул бы звук из примера провайдера, а не по ролику
     * пользователя.
     */
    public function up(): void
    {
        Schema::table('audio_models', function (Blueprint $table): void {
            $table->string('range_form')->nullable()->after('operation');
            $table->string('range_start_field')->nullable()->after('range_form');
            $table->string('range_end_field')->nullable()->after('range_start_field');
            $table->boolean('requires_prompt')->default(false)->after('prompt_field');
        });

        Schema::table('audio_generations', function (Blueprint $table): void {
            $table->unsignedInteger('range_start_seconds')->nullable()->after('duration_seconds');
            $table->unsignedInteger('range_end_seconds')->nullable()->after('range_start_seconds');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('audio_models', function (Blueprint $table): void {
            $table->dropColumn(['range_form', 'range_start_field', 'range_end_field', 'requires_prompt']);
        });

        Schema::table('audio_generations', function (Blueprint $table): void {
            $table->dropColumn(['range_start_seconds', 'range_end_seconds']);
        });
    }
};
