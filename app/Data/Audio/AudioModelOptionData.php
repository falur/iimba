<?php

declare(strict_types=1);

namespace App\Data\Audio;

use App\Enums\AudioKind;
use App\Enums\AudioOperation;
use Spatie\LaravelData\Data;

/**
 * Модель в выборе пользователя: название, описание, вид и примерная цена
 * одной генерации при значениях по умолчанию вместе с тем, за что эта цена
 * объявлена. Код модели, себестоимость провайдера и размер наценки
 * пользователю не показываются.
 */
final class AudioModelOptionData extends Data
{
    /**
     * @param  AudioOperation|null  $operation  операция изменения аудио, если вид её выбирает
     * @param  string  $priceBasisLabel  за что объявлена примерная цена
     * @param  bool  $offersDuration  предлагает ли модель выбрать длительность
     * @param  int|null  $durationMin  наименьшая длительность в секундах
     * @param  int|null  $durationMax  наибольшая длительность в секундах
     * @param  int|null  $defaultDurationSeconds  длительность, подставляемая в форму
     * @param  int|null  $maxPromptCharacters  предел длины текста, объявленный моделью
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?string $description,
        public AudioKind $kind,
        public ?AudioOperation $operation,
        public int $estimatedPrice,
        public string $priceBasisLabel,
        public bool $acceptsVoice,
        public bool $acceptsLyrics,
        public bool $offersDuration,
        public ?int $durationMin = null,
        public ?int $durationMax = null,
        public ?int $defaultDurationSeconds = null,
        public ?int $maxPromptCharacters = null,
    ) {}
}
