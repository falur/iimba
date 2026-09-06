<?php

declare(strict_types=1);

use App\Enums\Permission;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission as PermissionRecord;
use Spatie\Permission\PermissionRegistrar;

/**
 * Приведение имён прав к общей форме значений перечислений: сегменты составного
 * имени пишутся в snake_case, поэтому `users.viewAny` становится `users.view_any`.
 * Имена перечислены здесь строками, а не кейсами перечня: миграция — снимок
 * состояния на момент выпуска, и следующее переименование её не касается.
 */
return new class extends Migration
{
    /**
     * Старое имя права и его новая запись.
     *
     * @var array<string, string>
     */
    private const array RENAMED = [
        'users.viewAny' => 'users.view_any',
        'chat_models.viewAny' => 'chat_models.view_any',
        'chats.viewAny' => 'chats.view_any',
        'balance_operations.viewAny' => 'balance_operations.view_any',
        'roles.viewAny' => 'roles.view_any',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (self::RENAMED as $previousName => $currentName) {
            $this->rename(from: $previousName, to: $currentName);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (self::RENAMED as $previousName => $currentName) {
            $this->rename(from: $currentName, to: $previousName);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Переименовать право одним запросом: записей с таким именем не больше одной,
     * а перебор по одной означал бы запрос в цикле.
     */
    private function rename(string $from, string $to): void
    {
        PermissionRecord::query()
            ->where(column: 'name', operator: '=', value: $from)
            ->where(column: 'guard_name', operator: '=', value: Permission::GUARD)
            ->update(['name' => $to]);
    }
};
