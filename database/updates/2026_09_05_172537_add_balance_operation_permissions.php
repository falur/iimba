<?php

declare(strict_types=1);

use App\Enums\Permission;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission as PermissionRecord;
use Spatie\Permission\PermissionRegistrar;

/**
 * Права раздела денежных операций. Корректировка баланса отдельного права
 * не получает: она закрыта существующим правом изменения пользователя.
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
            Permission::BalanceOperationsViewAny,
            Permission::BalanceOperationsView,
        ];
    }
};
