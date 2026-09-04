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
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('name')->nullable()->change();
            $table->string('password')->nullable()->change();

            $table->timestamp('blocked_at')->nullable()->after('password');
            $table->timestamp('consent_at')->nullable()->after('blocked_at');
            $table->timestamp('last_login_at')->nullable()->after('consent_at');
        });
    }

    /**
     * Reverse the migrations.
     *
     * Вход по коду создаёт аккаунты без имени и без пароля, поэтому перед возвратом
     * колонок в NOT NULL пустые значения заполняются: иначе откат падает на данных.
     */
    public function down(): void
    {
        DB::table('users')->whereNull('name')->update(['name' => '']);
        DB::table('users')->whereNull('password')->update(['password' => '']);

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['blocked_at', 'consent_at', 'last_login_at']);

            $table->string('name')->nullable(false)->change();
            $table->string('password')->nullable(false)->change();
        });
    }
};
