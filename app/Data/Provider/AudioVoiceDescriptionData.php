<?php

declare(strict_types=1);

namespace App\Data\Provider;

use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Present;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

/**
 * Голос озвучки в терминах провайдера: идентификатор, которым он приходит
 * в запрос, показываемое имя и язык. Язык приходит только там, где провайдер
 * закодировал его в самом идентификаторе; иначе голос многоязычный.
 *
 * Имя — тот же идентификатор, но без отметки языка: в форме язык показан
 * отдельной подписью, и в имени он был бы повтором. Разбирает и то и другое
 * `App\Support\AudioVoiceIdentifier`.
 */
final class AudioVoiceDescriptionData extends Data
{
    public function __construct(
        #[Required, StringType]
        public string $voiceId,
        #[Required, StringType]
        public string $name,
        #[Present, Nullable, StringType]
        public ?string $language = null,
    ) {}

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'voiceId' => 'идентификатор голоса',
            'name' => 'название голоса',
            'language' => 'язык голоса',
        ];
    }
}
