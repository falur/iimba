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
     * Расшифровка речи в текст — четвёртый вид раздела аудио, и от трёх
     * остальных она отличается тремя вещами сразу.
     *
     * Результат приходит текстом, а не файлом, поэтому ему нужна своя
     * колонка генерации: медиатеке класть нечего.
     *
     * Число единиц тарификации берётся не из заказанной величины,
     * а из длительности загруженной записи, и источник объявляется записью
     * каталога: объявленная пользователю цена и удержанная обязаны считаться
     * одинаково.
     *
     * Запись уходит провайдеру полем, имя которого читается из схемы входа, —
     * так же, как исходный ролик у видео. Поле основного текста при этом
     * становится необязательным: модель расшифровки его не принимает вовсе.
     */
    public function up(): void
    {
        Schema::table('audio_generations', function (Blueprint $table): void {
            $table->text('transcript')->nullable()->after('lyrics');
        });

        Schema::table('audio_models', function (Blueprint $table): void {
            $table->string('duration_source')->default('parameter')->after('price_rule');
            $table->string('source_file_field')->nullable()->after('prompt_field');
            $table->string('prompt_field')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('audio_generations', function (Blueprint $table): void {
            $table->dropColumn('transcript');
        });

        Schema::table('audio_models', function (Blueprint $table): void {
            $table->dropColumn(['duration_source', 'source_file_field']);
        });
    }
};
