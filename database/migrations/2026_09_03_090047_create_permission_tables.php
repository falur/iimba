<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $teams = Config::boolean('permission.teams', false);
        $testing = Config::boolean('permission.testing', false);

        $permissions = Config::string('permission.table_names.permissions');
        $roles = Config::string('permission.table_names.roles');
        $modelHasPermissions = Config::string('permission.table_names.model_has_permissions');
        $modelHasRoles = Config::string('permission.table_names.model_has_roles');
        $roleHasPermissions = Config::string('permission.table_names.role_has_permissions');

        $pivotRole = $this->columnName('role_pivot_key', 'role_id');
        $pivotPermission = $this->columnName('permission_pivot_key', 'permission_id');
        $modelMorphKey = $this->columnName('model_morph_key', 'model_id');
        $teamForeignKey = $this->columnName('team_foreign_key', '');

        throw_if(
            $teams && $teamForeignKey === '',
            'Error: team_foreign_key on config/permission.php not loaded. Run [php artisan config:clear] and try again.'
        );

        $withTeams = $teams || $testing;

        Schema::create($permissions, static function (Blueprint $table): void {
            $table->id(); // permission id
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();

            $table->unique(['name', 'guard_name']);
        });

        Schema::create($roles, static function (Blueprint $table) use ($withTeams, $teamForeignKey): void {
            $table->id(); // role id
            if ($withTeams) { // permission.testing is a fix for sqlite testing
                $table->unsignedBigInteger($teamForeignKey)->nullable();
                $table->index($teamForeignKey, 'roles_team_foreign_key_index');
            }
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
            if ($withTeams) {
                $table->unique([$teamForeignKey, 'name', 'guard_name']);
            } else {
                $table->unique(['name', 'guard_name']);
            }
        });

        Schema::create($modelHasPermissions, static function (Blueprint $table) use ($permissions, $modelMorphKey, $teamForeignKey, $pivotPermission, $teams): void {
            $table->unsignedBigInteger($pivotPermission);

            $table->string('model_type');
            $table->unsignedBigInteger($modelMorphKey);
            $table->index([$modelMorphKey, 'model_type'], 'model_has_permissions_model_id_model_type_index');

            $table->foreign($pivotPermission)
                ->references('id') // permission id
                ->on($permissions)
                ->cascadeOnDelete();
            if ($teams) {
                $table->unsignedBigInteger($teamForeignKey);
                $table->index($teamForeignKey, 'model_has_permissions_team_foreign_key_index');

                $table->primary([$teamForeignKey, $pivotPermission, $modelMorphKey, 'model_type'],
                    'model_has_permissions_permission_model_type_primary');
            } else {
                $table->primary([$pivotPermission, $modelMorphKey, 'model_type'],
                    'model_has_permissions_permission_model_type_primary');
            }
        });

        Schema::create($modelHasRoles, static function (Blueprint $table) use ($roles, $modelMorphKey, $teamForeignKey, $pivotRole, $teams): void {
            $table->unsignedBigInteger($pivotRole);

            $table->string('model_type');
            $table->unsignedBigInteger($modelMorphKey);
            $table->index([$modelMorphKey, 'model_type'], 'model_has_roles_model_id_model_type_index');

            $table->foreign($pivotRole)
                ->references('id') // role id
                ->on($roles)
                ->cascadeOnDelete();
            if ($teams) {
                $table->unsignedBigInteger($teamForeignKey);
                $table->index($teamForeignKey, 'model_has_roles_team_foreign_key_index');

                $table->primary([$teamForeignKey, $pivotRole, $modelMorphKey, 'model_type'],
                    'model_has_roles_role_model_type_primary');
            } else {
                $table->primary([$pivotRole, $modelMorphKey, 'model_type'],
                    'model_has_roles_role_model_type_primary');
            }
        });

        Schema::create($roleHasPermissions, static function (Blueprint $table) use ($permissions, $roles, $pivotRole, $pivotPermission): void {
            $table->unsignedBigInteger($pivotPermission);
            $table->unsignedBigInteger($pivotRole);

            $table->foreign($pivotPermission)
                ->references('id') // permission id
                ->on($permissions)
                ->cascadeOnDelete();

            $table->foreign($pivotRole)
                ->references('id') // role id
                ->on($roles)
                ->cascadeOnDelete();

            $table->primary([$pivotPermission, $pivotRole], 'role_has_permissions_permission_id_role_id_primary');
        });

        $cacheStore = Config::string('permission.cache.store', 'default');

        Cache::store($cacheStore === 'default' ? null : $cacheStore)
            ->forget(Config::string('permission.cache.key'));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists(Config::string('permission.table_names.role_has_permissions'));
        Schema::dropIfExists(Config::string('permission.table_names.model_has_roles'));
        Schema::dropIfExists(Config::string('permission.table_names.model_has_permissions'));
        Schema::dropIfExists(Config::string('permission.table_names.roles'));
        Schema::dropIfExists(Config::string('permission.table_names.permissions'));
    }

    /**
     * Читает имя колонки, подставляя значение по умолчанию пакета, когда в конфигурации стоит null.
     */
    private function columnName(string $key, string $default): string
    {
        $value = Config::get("permission.column_names.{$key}");

        return is_string($value) && $value !== '' ? $value : $default;
    }
};
