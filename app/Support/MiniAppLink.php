<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Config\Repository as Config;
use Illuminate\Contracts\Routing\UrlGenerator;

/**
 * Адреса встроенного приложения Telegram. Кнопка сообщения обязана вести
 * на страницу-приёмник, а не на обычную страницу сайта: нажатие должно
 * оставлять человека внутри Telegram, а страница-приёмник — единственная,
 * которая умеет получить данные запуска у моста и войти по ним.
 */
final class MiniAppLink
{
    public function __construct(
        private readonly UrlGenerator $urlGenerator,
        private readonly Config $config,
    ) {}

    /**
     * Заведён ли бот. Пустая настройка выключает режим целиком: незаполненный
     * токен не должен ни открывать вход, ни обещать сообщения, а без учётного
     * имени бота ссылку подключения не собрать.
     */
    public function isBotConfigured(): bool
    {
        return trim($this->config->string('telegram.bot_token')) !== ''
            && trim($this->config->string('telegram.bot_username')) !== '';
    }

    /**
     * Ссылка на бота с одноразовым токеном подключения стартовым параметром.
     * Нажатие «Запустить» в Telegram заодно даёт боту право писать человеку.
     */
    public function botStartUrl(string $token): string
    {
        return 'https://t.me/'.trim(string: $this->config->string('telegram.bot_username'), characters: " \t\n\r\0\x0B@").'?start='.$token;
    }

    /**
     * Адрес страницы-приёмника. Переданный внутренний путь приложения
     * становится адресом назначения: страница уводит туда сразу после входа.
     */
    public function entryUrl(?string $destination = null): string
    {
        return $this->urlGenerator->route(
            name: 'telegram.entry',
            parameters: $destination === null ? [] : ['to' => $destination],
            absolute: true,
        );
    }
}
