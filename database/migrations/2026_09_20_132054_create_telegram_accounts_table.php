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
     * Подключение аккаунта к телеграм-боту. Единственность держат обе
     * уникальности: у аккаунта не больше одного Telegram, у Telegram
     * не больше одного аккаунта — иначе адресат сообщения стал бы
     * неоднозначным. Отключение — удаление записи, поэтому вместе
     * с аккаунтом уходит и подключение.
     */
    public function up(): void
    {
        Schema::create('telegram_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('telegram_user_id')->unique();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('username')->nullable();
            $table->timestamp('muted_at')->nullable();
            $table->timestamp('linked_at');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('telegram_accounts');
    }
};
