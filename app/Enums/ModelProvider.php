<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Провайдер, у которого работает модель. Пара «провайдер + код модели»
 * опознаёт запись любого каталога — и чатов, и изображений.
 */
enum ModelProvider: string
{
    case OpenRouter = 'openrouter';

    case Fal = 'fal';

    /**
     * Название провайдера для административной части.
     */
    public function label(): string
    {
        return match ($this) {
            self::OpenRouter => 'OpenRouter',
            self::Fal => 'fal',
        };
    }
}
