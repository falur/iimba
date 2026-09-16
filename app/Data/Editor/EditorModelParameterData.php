<?php

declare(strict_types=1);

namespace App\Data\Editor;

use App\Data\Image\ImageModelParameterData;
use Spatie\LaravelData\Data;

/**
 * Параметр модели для формы редактора: имя поля, его название для пользователя
 * и допустимые значения. Название берётся из перечисления, чтобы подписи
 * не разъезжались между разделом изображений и редактором.
 */
final class EditorModelParameterData extends Data
{
    /**
     * @param  array<int, string>  $values  допустимые значения параметра
     */
    public function __construct(
        public string $name,
        public string $title,
        public array $values,
    ) {}

    public static function fromParameter(ImageModelParameterData $parameter): self
    {
        return new self(
            name: $parameter->name->value,
            title: $parameter->name->label(),
            values: $parameter->values,
        );
    }
}
