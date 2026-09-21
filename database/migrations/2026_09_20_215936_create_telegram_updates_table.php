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
     * Обновления бота, полученные опросом. Строка пишется до разбора, а номер
     * последней строки служит подтверждением для Telegram, поэтому положение
     * опроса переживает перезапуск службы и очистку Redis.
     *
     * Уникальность номера обновления и есть защита от повтора: одно и то же
     * обновление приходит с тем же номером сколько угодно раз, и второй строки
     * по нему не появится — значит, не появится и второго ответа человеку.
     */
    public function up(): void
    {
        Schema::create('telegram_updates', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('update_id')->unique();
            $table->string('kind')->nullable();
            $table->unsignedBigInteger('telegram_user_id')->nullable()->index();
            $table->string('start_token')->nullable();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('username')->nullable();
            $table->text('payload');
            $table->timestamp('received_at')->index();
            $table->timestamp('processed_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('telegram_updates');
    }
};
