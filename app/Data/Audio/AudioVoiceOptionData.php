<?php

declare(strict_types=1);

namespace App\Data\Audio;

use Spatie\LaravelData\Data;

/**
 * Голос в выборе пользователя: показываемое имя, язык и адрес образца
 * звучания. Идентификатор голоса у провайдера пользователю не показывается.
 */
final class AudioVoiceOptionData extends Data
{
    /**
     * @param  string|null  $language  язык голоса; `null` — многоязычный
     * @param  string|null  $previewUrl  адрес образца; `null` — образец ещё не снят
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?string $language = null,
        public ?string $previewUrl = null,
    ) {}
}
