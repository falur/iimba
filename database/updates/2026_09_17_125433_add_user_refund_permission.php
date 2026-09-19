<?php

declare(strict_types=1);

use App\Enums\Permission;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission as PermissionRecord;
use Spatie\Permission\PermissionRegistrar;

/**
 * Право возврата средств. Оно живёт рядом с правами пользователей, а не
 * платежей: возврат делается в карточке пользователя, а раздел «Платежи»
 * остаётся нередактируемым. Право отдельное от изменения пользователя:
 * возврат двигает деньги наружу, и открывать его вместе с правкой имени
 * и почты незачем.
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach ($this->permissions() as $permission) {
            PermissionRecord::findOrCreate($permission->value, Permission::GUARD);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        PermissionRecord::query()
            ->whereIn('name', array_map(
                static fn (Permission $permission): string => $permission->value,
                $this->permissions(),
            ))
            ->where('guard_name', Permission::GUARD)
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @return array<int, Permission>
     */
    private function permissions(): array
    {
        return [
            Permission::UsersRefund,
        ];
    }
};
