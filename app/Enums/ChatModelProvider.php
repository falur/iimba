<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Провайдер, у которого работает модель. Пара «провайдер + код модели»
 * опознаёт запись каталога.
 */
enum ChatModelProvider: string
{
    case OpenRouter = 'openrouter';

    /**
     * Название провайдера для административной части.
     */
    public function label(): string
    {
        return match ($this) {
            self::OpenRouter => 'OpenRouter',
        };
    }
}
