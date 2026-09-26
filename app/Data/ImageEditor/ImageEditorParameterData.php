<?php

declare(strict_types=1);

namespace App\Data\ImageEditor;

use App\Data\Image\ImageModelParameterData;
use App\Enums\ImageParameter;
use Spatie\LaravelData\Data;

/**
 * Параметр генерации в форме редактора: имя для запроса, подпись для человека
 * и допустимые значения. Подпись приходит с сервера, чтобы редактор
 * не заводил собственный перевод имён параметров.
 */
final class ImageEditorParameterData extends Data
{
    /**
     * @param  array<int, string>  $values  допустимые значения параметра
     */
    public function __construct(
        public ImageParameter $name,
        public string $label,
        public array $values,
    ) {}

    public static function fromModelParameter(ImageModelParameterData $parameter): self
    {
        return new self(
            name: $parameter->name,
            label: $parameter->name->label(),
            values: $parameter->values,
        );
    }
}
