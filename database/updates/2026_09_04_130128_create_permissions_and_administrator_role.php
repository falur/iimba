<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission as PermissionRecord;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (Permission::names() as $name) {
            PermissionRecord::findOrCreate($name, Permission::GUARD);
        }

        $this->createAdministratorRole();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Role::query()
            ->whereKey(Role::ADMINISTRATOR_ID)
            ->delete();

        PermissionRecord::query()
            ->whereIn('name', Permission::names())
            ->where('guard_name', Permission::GUARD)
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Системная роль опознаётся по идентификатору, поэтому он задаётся явно,
     * а не берётся у последовательности: иначе роль зависела бы от того,
     * заводились ли роли до развёртывания.
     */
    private function createAdministratorRole(): void
    {
        if (Role::query()->whereKey(Role::ADMINISTRATOR_ID)->exists()) {
            return;
        }

        $role = new Role([
            'name' => Role::ADMINISTRATOR_NAME,
            'guard_name' => Permission::GUARD,
        ]);

        $role->setAttribute($role->getKeyName(), Role::ADMINISTRATOR_ID);
        $role->save();

        $this->syncRoleSequence();
    }

    /**
     * Явно вставленный идентификатор не двигает последовательность,
     * поэтому следующая созданная роль попыталась бы занять тот же номер.
     */
    private function syncRoleSequence(): void
    {
        $table = (new Role)->getTable();

        DB::statement(
            "SELECT setval(pg_get_serial_sequence('{$table}', 'id'), (SELECT MAX(id) FROM {$table}))"
        );
    }
};
