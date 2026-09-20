<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Config\Repository as Config;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Str;

/**
 * Одноразовые токены подключения к боту. В базе они не живут: это пропуск
 * со сроком в минутах, без счётчика попыток и без истории, а его потеря стоит
 * одного повторного нажатия кнопки в кабинете.
 *
 * Записей на токен две — по самому токену и по аккаунту, — чтобы новый запрос
 * гасил прежний токен того же аккаунта: иначе на один аккаунт действовало бы
 * сразу несколько пропусков.
 *
 * Длина и состав ограничены Telegram: стартовый параметр ссылки — не длиннее
 * 64 знаков из латиницы, цифр, `_` и `-`.
 */
final class TelegramLinkTokens
{
    /** Длина токена: заметно меньше предела Telegram и не подбирается перебором. */
    private const int TOKEN_LENGTH = 32;

    public function __construct(
        private readonly Cache $cache,
        private readonly Config $config,
    ) {}

    /**
     * Выдать аккаунту новый токен, погасив прежний.
     */
    public function issue(int $userId): string
    {
        $this->revoke($userId);

        $token = Str::random(self::TOKEN_LENGTH);
        $lifetime = $this->lifetimeSeconds();

        $this->cache->put(key: $this->tokenKey($token), value: $userId, ttl: $lifetime);
        $this->cache->put(key: $this->accountKey($userId), value: $token, ttl: $lifetime);

        return $token;
    }

    /**
     * Обменять токен на аккаунт и погасить его. Просроченный и неизвестный
     * токен ничего не открывают: разницы между ними для вызывающего нет.
     */
    public function redeem(string $token): ?int
    {
        $userId = $this->cache->get($this->tokenKey($token));

        if (! is_int($userId)) {
            return null;
        }

        $this->cache->forget($this->tokenKey($token));
        $this->cache->forget($this->accountKey($userId));

        return $userId;
    }

    /**
     * Погасить действующий токен аккаунта, если он есть.
     */
    public function revoke(int $userId): void
    {
        $token = $this->cache->get($this->accountKey($userId));

        if (is_string($token)) {
            $this->cache->forget($this->tokenKey($token));
        }

        $this->cache->forget($this->accountKey($userId));
    }

    private function lifetimeSeconds(): int
    {
        return $this->config->integer('telegram.link_token_lifetime_minutes') * 60;
    }

    private function tokenKey(string $token): string
    {
        return 'telegram:link-token:'.$token;
    }

    private function accountKey(int $userId): string
    {
        return 'telegram:link-account:'.$userId;
    }
}
