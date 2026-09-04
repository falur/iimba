<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\RoleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Spatie\Permission\Models\Role as PackageRole;

/**
 * Роль приложения. Наследует роль пакета, чтобы у ролей были фабрика
 * и собственная точка расширения, а тип роли в коде был один.
 */
final class Role extends PackageRole
{
    /** @use HasFactory<RoleFactory> */
    use HasFactory;

    /**
     * Системная роль администратора создаётся первой записью таблицы ролей,
     * поэтому опознаётся по идентификатору, а не по названию.
     */
    public const int ADMINISTRATOR_ID = 1;

    /**
     * Название системной роли при создании. Переименование запрещено,
     * но опознавание по названию всё равно не используется.
     */
    public const string ADMINISTRATOR_NAME = 'Администратор';

    /**
     * Системная ли это роль. Она даёт полный доступ независимо от набора своих прав,
     * не удаляется и не переименовывается.
     */
    public function isAdministrator(): bool
    {
        return $this->getKey() === self::ADMINISTRATOR_ID;
    }
}
