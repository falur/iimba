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
     * Идентификатор подготовительной ступени двухступенчатой генерации.
     * Провайдер выставляет счёт за каждое обращение отдельно, поэтому
     * без этой колонки суточная сверка находила бы счёт одной только
     * озвучки и возвращала пользователю стоимость подготовки, уже
     * заплаченную провайдеру. У одноступенчатой генерации колонка пуста.
     */
    public function up(): void
    {
        Schema::table('audio_generations', function (Blueprint $table): void {
            $table->string('preparation_request_id')->nullable()->after('provider_request_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('audio_generations', function (Blueprint $table): void {
            $table->dropColumn('preparation_request_id');
        });
    }
};
