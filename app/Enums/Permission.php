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

    case UsersViewAny = 'users.view_any';
    case UsersView = 'users.view';
    case UsersCreate = 'users.create';
    case UsersUpdate = 'users.update';
    case UsersDelete = 'users.delete';
    case UsersRefund = 'users.refund';
    case UsersViewGallery = 'users.view_gallery';

    case ChatModelsViewAny = 'chat_models.view_any';
    case ChatModelsView = 'chat_models.view';
    case ChatModelsUpdate = 'chat_models.update';

    case ChatsViewAny = 'chats.view_any';
    case ChatsView = 'chats.view';

    case ImageModelsViewAny = 'image_models.view_any';
    case ImageModelsView = 'image_models.view';
    case ImageModelsUpdate = 'image_models.update';

    case ImageGenerationsViewAny = 'image_generations.view_any';
    case ImageGenerationsView = 'image_generations.view';

    case VideoModelsViewAny = 'video_models.view_any';
    case VideoModelsView = 'video_models.view';
    case VideoModelsUpdate = 'video_models.update';

    case VideoGenerationsViewAny = 'video_generations.view_any';
    case VideoGenerationsView = 'video_generations.view';

    case AudioModelsViewAny = 'audio_models.view_any';
    case AudioModelsView = 'audio_models.view';
    case AudioModelsUpdate = 'audio_models.update';

    case AudioVoicesViewAny = 'audio_voices.view_any';
    case AudioVoicesView = 'audio_voices.view';
    case AudioVoicesUpdate = 'audio_voices.update';

    case AudioGenerationsViewAny = 'audio_generations.view_any';
    case AudioGenerationsView = 'audio_generations.view';

    case BalanceOperationsViewAny = 'balance_operations.view_any';
    case BalanceOperationsView = 'balance_operations.view';

    case PaymentsViewAny = 'payments.view_any';
    case PaymentsView = 'payments.view';

    case ArticlesViewAny = 'articles.view_any';
    case ArticlesView = 'articles.view';
    case ArticlesCreate = 'articles.create';
    case ArticlesUpdate = 'articles.update';
    case ArticlesDelete = 'articles.delete';

    case RolesViewAny = 'roles.view_any';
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
            self::UsersRefund => 'Пользователи: возврат средств',
            self::UsersViewGallery => 'Пользователи: галерея редактора изображений',
            self::ChatModelsViewAny => 'Каталог моделей: список',
            self::ChatModelsView => 'Каталог моделей: карточка',
            self::ChatModelsUpdate => 'Каталог моделей: изменение',
            self::ChatsViewAny => 'Чаты: список',
            self::ChatsView => 'Чаты: карточка',
            self::ImageModelsViewAny => 'Модели изображений: список',
            self::ImageModelsView => 'Модели изображений: карточка',
            self::ImageModelsUpdate => 'Модели изображений: изменение',
            self::ImageGenerationsViewAny => 'Генерации изображений: список',
            self::ImageGenerationsView => 'Генерации изображений: карточка',
            self::VideoModelsViewAny => 'Модели видео: список',
            self::VideoModelsView => 'Модели видео: карточка',
            self::VideoModelsUpdate => 'Модели видео: изменение',
            self::VideoGenerationsViewAny => 'Генерации видео: список',
            self::VideoGenerationsView => 'Генерации видео: карточка',
            self::AudioModelsViewAny => 'Модели аудио: список',
            self::AudioModelsView => 'Модели аудио: карточка',
            self::AudioModelsUpdate => 'Модели аудио: изменение',
            self::AudioVoicesViewAny => 'Голоса: список',
            self::AudioVoicesView => 'Голоса: карточка',
            self::AudioVoicesUpdate => 'Голоса: изменение',
            self::AudioGenerationsViewAny => 'Генерации аудио: список',
            self::AudioGenerationsView => 'Генерации аудио: карточка',
            self::BalanceOperationsViewAny => 'Денежные операции: список',
            self::BalanceOperationsView => 'Денежные операции: карточка',
            self::PaymentsViewAny => 'Платежи: список',
            self::PaymentsView => 'Платежи: карточка',
            self::ArticlesViewAny => 'Записки: список',
            self::ArticlesView => 'Записки: карточка',
            self::ArticlesCreate => 'Записки: создание',
            self::ArticlesUpdate => 'Записки: изменение',
            self::ArticlesDelete => 'Записки: удаление',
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
