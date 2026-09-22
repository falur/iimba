<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\Telegram\MiniAppLaunchData;
use Illuminate\Contracts\Session\Session;

/**
 * Сеанс встроенного приложения Telegram: отметка в сессии и проверенные данные
 * запуска, ждущие входа по коду.
 *
 * Отметка живёт до конца сессии и решает два вопроса: подключать ли Telegram
 * к аккаунту по завершении входа по коду и какую раскладку отдавать страницам.
 * Сама по себе она ничего не открывает — доступ к разделам по-прежнему даёт
 * только вход.
 */
final class MiniAppSession
{
    /** Отметка сеанса: страницы отдаются раскладкой встроенного приложения. */
    public const string FLAG_KEY = 'telegram.mini_app';

    /** Проверенные данные запуска, ждущие входа по коду. */
    private const string LAUNCH_KEY = 'telegram.mini_app_launch';

    public function __construct(private readonly Session $session) {}

    /**
     * Отметить сеанс встроенного приложения.
     */
    public function markActive(): void
    {
        $this->session->put(key: self::FLAG_KEY, value: true);
    }

    /**
     * Идёт ли сеанс во встроенном приложении.
     */
    public function isActive(): bool
    {
        return $this->session->get(self::FLAG_KEY) === true;
    }

    /**
     * Запомнить проверенные данные запуска до конца входа по коду: подключать
     * Telegram есть к чему только после того, как аккаунт стал известен.
     */
    public function rememberLaunch(MiniAppLaunchData $launch): void
    {
        $this->session->put(key: self::LAUNCH_KEY, value: $launch->toArray());
    }

    /**
     * Данные запуска, ждущие входа, или `null`, если ждать нечего.
     */
    public function launch(): ?MiniAppLaunchData
    {
        $launch = $this->session->get(self::LAUNCH_KEY);

        return is_array($launch) ? MiniAppLaunchData::from($launch) : null;
    }

    /**
     * Стереть данные запуска: подключение состоялось либо стало ненужным.
     */
    public function forgetLaunch(): void
    {
        $this->session->forget(self::LAUNCH_KEY);
    }
}
