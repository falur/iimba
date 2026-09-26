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
     * Обязательность текста песни — свойство записи каталога рядом
     * с обязательностью основного текста. Схема входа объявляет это поле
     * необязательным, а часть моделей без него отвечает отказом: узнаётся
     * такое расхождение только живой генерацией, поэтому признак приходит
     * из перечня приложения синхронизацией, как и остальные его свойства.
     *
     * Без него запуск уходил бы к провайдеру заведомо негодным: пользователь
     * видел бы «Ошибка» вместо подписи под полем, а разбирался бы с этим
     * возврат удержания.
     */
    public function up(): void
    {
        Schema::table('audio_models', function (Blueprint $table): void {
            $table->boolean('requires_lyrics')->default(false)->after('lyrics_field');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('audio_models', function (Blueprint $table): void {
            $table->dropColumn('requires_lyrics');
        });
    }
};
