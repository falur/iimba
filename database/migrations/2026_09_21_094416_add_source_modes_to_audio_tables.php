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
     * Режимы раздела аудио, начинающиеся с готового файла: озвучка образцом
     * голоса, изменение записи и звук к ролику.
     *
     * Операция — что именно модель делает с записью внутри вида изменения —
     * свойство записи каталога: провайдер отдаёт переделку, продление,
     * очистку и разделение разными эндпоинтами со своими ценами.
     *
     * Вид исходного файла объявлен перечнем приложения, а не выведен
     * из схемы: часть моделей принимает и запись, и ролик сразу, а шлём
     * мы им что-то одно. От него зависят допустимые форматы загрузки
     * и история, из которой предлагается выбор готового файла.
     *
     * Подготовительный эндпоинт — первая ступень двухступенчатой озвучки:
     * она превращает образец в слепок голоса, и у неё своя формула
     * количества единиц и своя цена провайдера, которую снимает та же
     * синхронизация. Объявленная цена модели — сумма двух ступеней, поэтому
     * без цены подготовки модель в каталог не берётся. Рядом хранится имя
     * поля, которым слепок подставляется во вторую ступень: его читает
     * из схемы входа та же синхронизация, и без него запрос не собрать.
     *
     * Исходная генерация записывается ссылкой без внешнего ключа: она ведёт
     * то в генерации аудио, то в генерации видео — куда именно, говорит вид
     * исходного файла модели, — а сам файл к этому моменту уже скопирован
     * в новую генерацию, и удаление исходной записи её не ломает.
     */
    public function up(): void
    {
        Schema::table('audio_models', function (Blueprint $table): void {
            $table->string('operation')->nullable()->after('kind');
            $table->string('source_file_kind')->nullable()->after('source_file_field');
            $table->string('preparation_model_code')->nullable()->after('provider_unit_price');
            $table->json('preparation_price_rule')->nullable()->after('preparation_model_code');
            $table->string('preparation_provider_billing_unit')->nullable()->after('preparation_price_rule');
            $table->unsignedBigInteger('preparation_provider_unit_price')->nullable()->after('preparation_provider_billing_unit');
            $table->string('preparation_result_field')->nullable()->after('preparation_provider_unit_price');
        });

        DB::statement(
            'ALTER TABLE audio_models ADD CONSTRAINT audio_models_preparation_unit_price_non_negative CHECK (preparation_provider_unit_price IS NULL OR preparation_provider_unit_price >= 0)'
        );

        Schema::table('audio_generations', function (Blueprint $table): void {
            $table->unsignedBigInteger('source_generation_id')->nullable()->after('audio_voice_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('audio_models', function (Blueprint $table): void {
            $table->dropColumn([
                'operation',
                'source_file_kind',
                'preparation_model_code',
                'preparation_price_rule',
                'preparation_provider_billing_unit',
                'preparation_provider_unit_price',
                'preparation_result_field',
            ]);
        });

        Schema::table('audio_generations', function (Blueprint $table): void {
            $table->dropColumn('source_generation_id');
        });
    }
};
