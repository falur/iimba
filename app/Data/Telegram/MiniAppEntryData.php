<?php

declare(strict_types=1);

namespace App\Data\Telegram;

use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Regex;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

/**
 * Обращение страницы-приёмника: подписанные данные запуска, полученные у моста
 * Telegram, и необязательный адрес назначения.
 *
 * Адрес назначения обязан быть внутренним путём приложения: он приходит
 * из браузера, и открытый переход по нему увёл бы вошедшего человека на чужой
 * сайт. Поэтому правило допускает только путь, начинающийся с одной косой
 * черты и без обратной косой — второй знак отсекает переход на другой узел.
 */
final class MiniAppEntryData extends Data
{
    public function __construct(
        #[Required, StringType, Max(4096)]
        public string $initData,
        #[Nullable, StringType, Max(255), Regex('#^/(?![/\\\\])[^\s]*$#')]
        public ?string $destination = null,
    ) {}

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'initData' => 'данные запуска',
            'destination' => 'адрес назначения',
        ];
    }
}
