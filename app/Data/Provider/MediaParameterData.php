<?php

declare(strict_types=1);

namespace App\Data\Provider;

use App\Enums\MediaParameterForm;
use Spatie\LaravelData\Data;

/**
 * Значение параметра генерации в терминах провайдера: имя его поля, значение
 * строкой и форма, в которой значение уходит наружу. Доменных перечислений
 * слой интеграций не знает — иначе каждый новый домен просачивался бы в него
 * своими параметрами.
 *
 * Форма по умолчанию выводится реализацией провайдера из самого значения;
 * домен задаёт её явно там, где знает объявленный схемой тип.
 */
final class MediaParameterData extends Data
{
    public function __construct(
        public string $name,
        public string $value,
        public MediaParameterForm $form = MediaParameterForm::Auto,
    ) {}
}
