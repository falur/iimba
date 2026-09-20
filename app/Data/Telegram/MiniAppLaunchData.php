<?php

declare(strict_types=1);

namespace App\Data\Telegram;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;

/**
 * Проверенные данные запуска встроенного приложения. До приложения они доходят
 * только пройдя проверку подписи ключом бота и проверку свежести: всё, что
 * отделяет настоящее открытие из Telegram от подставленных данных, — этот ключ.
 *
 * Идентификатор пользователя Telegram служит и адресом личного чата с ботом.
 * Имя и учётное имя приходят от Telegram и обновляются на каждом открытии:
 * человек мог сменить их с прошлого раза.
 */
final class MiniAppLaunchData extends Data
{
    /**
     * @param  string|null  $startParam  стартовый параметр прямой ссылки на приложение
     */
    public function __construct(
        public int $telegramUserId,
        public CarbonImmutable $authorizedAt,
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $username = null,
        public ?string $startParam = null,
    ) {}
}
