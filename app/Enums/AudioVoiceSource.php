<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Откуда взят перечень голосов модели. Часть моделей объявляет голоса прямо
 * в схеме входа, у остальных поле голоса объявлено свободной строкой
 * с единственным значением по умолчанию — там перечень задаёт приложение
 * и меняет его выпуском новой версии.
 */
enum AudioVoiceSource: string
{
    /** Перечень объявлен схемой входа модели у провайдера. */
    case ProviderSchema = 'provider_schema';

    /** Перечень задан настройкой приложения. */
    case ApplicationSettings = 'application_settings';

    /**
     * Название источника для административной части.
     */
    public function label(): string
    {
        return match ($this) {
            self::ProviderSchema => 'Схема модели',
            self::ApplicationSettings => 'Настройка приложения',
        };
    }
}
