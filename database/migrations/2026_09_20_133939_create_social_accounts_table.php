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
     * Привязка профиля соцсети к аккаунту хранится отдельной таблицей, а не
     * колонками в `users`: третий провайдер не потребует миграции таблицы
     * аккаунтов. Уже заведённые аккаунты миграция не трогает — привязок
     * у них нет, и вход по коду работает как прежде.
     */
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider');
            $table->string('provider_user_id');
            $table->timestamps();

            // Один профиль соцсети принадлежит одному аккаунту.
            $table->unique(['provider', 'provider_user_id']);
            // У аккаунта не больше одной привязки на провайдера.
            $table->unique(['user_id', 'provider']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('social_accounts');
    }
};
