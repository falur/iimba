<?php

declare(strict_types=1);

namespace App\Data\Chat;

use App\Models\Chat;
use Spatie\LaravelData\Attributes\Validation\IntegerType;
use Spatie\LaravelData\Attributes\Validation\Max;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Data;

/**
 * Настройки чата: текущая модель и глубина контекста. Глубина — сколько
 * последних сообщений уходит в запрос вместе с новым; ноль означает
 * отключённый контекст.
 */
final class ChatSettingsData extends Data
{
    public function __construct(
        #[Required, IntegerType, Min(1)]
        public int $chatModelId,
        #[Required, IntegerType, Min(Chat::MIN_CONTEXT_DEPTH), Max(Chat::MAX_CONTEXT_DEPTH)]
        public int $contextDepth,
    ) {}

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'chatModelId' => 'модель',
            'contextDepth' => 'глубина контекста',
        ];
    }
}
