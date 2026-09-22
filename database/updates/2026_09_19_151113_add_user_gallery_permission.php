<?php

declare(strict_types=1);

use App\Enums\Permission;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission as PermissionRecord;
use Spatie\Permission\PermissionRegistrar;

/**
 * Право просмотра галереи редактора изображений. Оно живёт рядом с правами
 * пользователей, потому что вкладка галереи стоит в карточке пользователя,
 * а своего раздела у галереи нет. Право отдельное: галерея — личные файлы
 * пользователя, и открывать их вместе со списком его генераций незачем.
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
            Permission::UsersViewGallery,
        ];
    }
};
