<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Перечень прав доступа административной части. Единственный источник имён прав:
 * из него их создаёт update-миграция и по нему же их проверяют правила доступа.
 *
 * Новое право появляется только новой update-миграцией вместе с новым значением здесь.
 */
enum Permission: string
{
    case AdminAccess = 'admin.access';

    case UsersViewAny = 'users.viewAny';
    case UsersView = 'users.view';
    case UsersCreate = 'users.create';
    case UsersUpdate = 'users.update';
    case UsersDelete = 'users.delete';

    case RolesViewAny = 'roles.viewAny';
    case RolesView = 'roles.view';
    case RolesCreate = 'roles.create';
    case RolesUpdate = 'roles.update';
    case RolesDelete = 'roles.delete';

    /**
     * Guard, под которым заводятся и проверяются все права приложения.
     */
    public const string GUARD = 'web';

    /**
     * Имена всех прав перечня.
     *
     * @return array<int, string>
     */
    public static function names(): array
    {
        return array_map(
            static fn (self $permission): string => $permission->value,
            self::cases(),
        );
    }

    /**
     * Название права для административной части.
     */
    public function label(): string
    {
        return match ($this) {
            self::AdminAccess => 'Вход в административную часть',
            self::UsersViewAny => 'Пользователи: список',
            self::UsersView => 'Пользователи: карточка',
            self::UsersCreate => 'Пользователи: создание',
            self::UsersUpdate => 'Пользователи: изменение',
            self::UsersDelete => 'Пользователи: удаление',
            self::RolesViewAny => 'Роли: список',
            self::RolesView => 'Роли: карточка',
            self::RolesCreate => 'Роли: создание',
            self::RolesUpdate => 'Роли: изменение',
            self::RolesDelete => 'Роли: удаление',
        };
    }

    /**
     * Название права по его имени. Неизвестное имя возвращается как есть:
     * права, снятые с перечня, остаются читаемыми в интерфейсе.
     */
    public static function labelFor(string $name): string
    {
        return self::tryFrom($name)?->label() ?? $name;
    }
}
