<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Постоянный код входа для проверяющих аккаунтов: его выдаёт администратор,
     * и он не истекает. Код хранится зашифрованным, поэтому колонка `text`:
     * шифротекст шестизначного кода занимает около двух сотен знаков.
     * Признак отделён от кода — снятый признак закрывает вход, не стирая код.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->text('permanent_login_code')->nullable()->after('password');
            $table->boolean('permanent_login_code_enabled')->default(false)->after('permanent_login_code');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['permanent_login_code', 'permanent_login_code_enabled']);
        });
    }
};
