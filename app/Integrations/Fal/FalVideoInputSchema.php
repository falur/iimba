<?php

declare(strict_types=1);

namespace App\Integrations\Fal;

use App\Data\Video\VideoModelParameterData;
use App\Enums\MediaParameterForm;
use App\Enums\MediaSourceFileField;
use App\Enums\VideoGenerationMode;
use App\Enums\VideoParameter;
use App\Support\VideoDuration;

/**
 * Разбор схемы входа модели видео у провайдера. Приложение берёт из неё только
 * те параметры, которые умеет показать и оценить, — длительность, разрешение,
 * соотношение сторон и звук, — и поле исходного файла. Прочие параметры схемы
 * отбрасываются и в запрос не уходят: провайдер применяет к ним свои значения
 * по умолчанию.
 */
final class FalVideoInputSchema
{
    public function __construct(private readonly FalSchemaProperties $properties) {}

    /**
     * Параметры генерации с допустимыми значениями.
     *
     * @return array<int, VideoModelParameterData>
     */
    public function parametersOf(mixed $schema): array
    {
        $properties = $this->properties->inputPropertiesOf($schema);
        $parameters = [];

        foreach (VideoParameter::cases() as $parameter) {
            $property = $properties[$parameter->value] ?? null;
            $values = $this->allowedValues(property: $property, parameter: $parameter);

            if ($values === []) {
                continue;
            }

            $parameters[] = new VideoModelParameterData(
                name: $parameter,
                values: $values,
                form: $this->formOf($property),
            );
        }

        return $parameters;
    }

    /**
     * Каким полем модель принимает исходный файл. У оживления изображения это
     * адрес изображения, у изменения видео — адрес ролика; режим без своего
     * поля приложению не подходит.
     */
    public function sourceFileFieldOf(mixed $schema, VideoGenerationMode $mode): ?MediaSourceFileField
    {
        if (! $mode->requiresSourceFile()) {
            return null;
        }

        $properties = $this->properties->inputPropertiesOf($schema);

        $candidates = $mode->requiresSourceVideo()
            ? [MediaSourceFileField::VideoUrl]
            : [MediaSourceFileField::ImageUrl, MediaSourceFileField::ImageUrls, MediaSourceFileField::StartImageUrl];

        foreach ($candidates as $field) {
            if (array_key_exists(key: $field->value, array: $properties)) {
                return $field;
            }
        }

        return null;
    }

    /**
     * В какой форме провайдер ждёт значение параметра. Тип объявляет схема:
     * длительность бывает и строкой, и числом, а звук — булевым признаком.
     */
    private function formOf(mixed $property): MediaParameterForm
    {
        if (! is_array($property)) {
            return MediaParameterForm::Text;
        }

        return MediaParameterForm::forSchemaType(
            isInteger: $this->properties->hasType(description: $property, type: 'integer'),
            isBoolean: $this->properties->hasType(description: $property, type: 'boolean'),
        );
    }

    /**
     * Допустимые значения параметра.
     *
     * @return array<int, string>
     */
    private function allowedValues(mixed $property, VideoParameter $parameter): array
    {
        return match ($parameter) {
            VideoParameter::GenerateAudio => $this->booleanValues($property),
            VideoParameter::Duration => $this->durationValues($property),
            default => $this->enumeratedValues($property),
        };
    }

    /**
     * Значения признака звука: булево свойство схемы даёт выбор из двух,
     * а его отсутствие означает, что звуком модель не управляет.
     *
     * @return array<int, string>
     */
    private function booleanValues(mixed $property): array
    {
        if (! is_array($property)) {
            return [];
        }

        return $this->properties->hasType(description: $property, type: 'boolean') ? ['false', 'true'] : [];
    }

    /**
     * Допустимые длительности. Провайдер объявляет их перечислением — строками
     * вроде `8s`, строками-цифрами или числами — либо парой границ, из которой
     * берутся целые секунды. Значения, из которых число секунд не выводится,
     * отбрасываются: цену по ним объявить нельзя.
     *
     * @return array<int, string>
     */
    private function durationValues(mixed $property): array
    {
        $values = [];

        foreach ($this->properties->enumerationsOf($property) as $value) {
            $normalized = $this->normalize($value);

            if ($normalized === null || VideoDuration::secondsOf($normalized) === null) {
                continue;
            }

            if (! in_array(needle: $normalized, haystack: $values, strict: true)) {
                $values[] = $normalized;
            }
        }

        if ($values !== []) {
            return $values;
        }

        return $this->rangeValues($property);
    }

    /**
     * Длительности из пары границ схемы. Границы лежат то прямо в свойстве,
     * то в одном из вариантов типа, поэтому берутся крайние из найденных.
     *
     * @return array<int, string>
     */
    private function rangeValues(mixed $property): array
    {
        $minimum = $this->boundOf(description: $property, key: 'minimum');
        $maximum = $this->boundOf(description: $property, key: 'maximum');

        if ($minimum === null || $maximum === null) {
            return [];
        }

        return VideoDuration::valuesForRange(minimum: $minimum, maximum: $maximum);
    }

    /**
     * Граница числового свойства, найденная по всему его описанию.
     */
    private function boundOf(mixed $description, string $key): ?int
    {
        if (! is_array($description)) {
            return null;
        }

        foreach ($description as $name => $value) {
            if ($name === $key && is_int($value)) {
                return $value;
            }

            if (is_array($value)) {
                $found = $this->boundOf(description: $value, key: $key);

                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    /**
     * Значения перечисления параметра, у которого допустимые значения задаёт
     * только перечисление.
     *
     * @return array<int, string>
     */
    private function enumeratedValues(mixed $property): array
    {
        $values = [];

        foreach ($this->properties->enumerationsOf($property) as $value) {
            $normalized = $this->normalize($value);

            if ($normalized !== null && ! in_array(needle: $normalized, haystack: $values, strict: true)) {
                $values[] = $normalized;
            }
        }

        return $values;
    }

    /**
     * Значение перечисления строкой. Число провайдер объявляет и целым,
     * и дробным; дробное к нашим параметрам не относится и отбрасывается.
     */
    private function normalize(mixed $value): ?string
    {
        if (is_string($value)) {
            return $value === '' ? null : $value;
        }

        return is_int($value) && $value > 0 ? (string) $value : null;
    }
}
