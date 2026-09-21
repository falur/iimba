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
     * Одноразовые коды подключения к боту из ссылки кабинета. В кэше они жить
     * не могут: исчезнувшая запись молча ломает ссылку, которую человек
     * получил и отложил, а срок её жизни — месяц.
     *
     * У аккаунта не больше одного живого кода: новый запрос гасит прежний,
     * и держит это уникальность, а не проверка в коде. Удаление аккаунта
     * уносит код за собой.
     */
    public function up(): void
    {
        Schema::create('telegram_link_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('token')->unique();
            $table->timestamp('expires_at');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('telegram_link_tokens');
    }
};
