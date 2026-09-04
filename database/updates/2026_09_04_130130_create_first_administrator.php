<?php

declare(strict_types=1);

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $email = Config::string('admin.email');
        $password = Config::string('admin.password');

        if ($email === '' || $password === '') {
            Log::warning(
                'Первый администратор не создан: не заданы ADMIN_EMAIL и ADMIN_PASSWORD. '
                .'Роль администратора создана, назначить её нужно вручную.'
            );

            return;
        }

        $administrator = User::query()->firstOrNew(['email' => $email]);
        $administrator->password = $password;
        $administrator->save();

        $administrator->assignRole(Role::ADMINISTRATOR_ID);

        Log::info('Создан первый администратор.', ['user_id' => $administrator->getKey()]);
    }

    /**
     * Reverse the migrations.
     *
     * Аккаунт не удаляется: к моменту отката у него уже могут быть свои данные.
     * Снимается только системная роль.
     */
    public function down(): void
    {
        $email = Config::string('admin.email');

        if ($email === '') {
            return;
        }

        User::query()
            ->where('email', $email)
            ->first()
            ?->removeRole(Role::ADMINISTRATOR_ID);
    }
};
