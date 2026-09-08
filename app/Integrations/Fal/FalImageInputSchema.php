<?php

declare(strict_types=1);

namespace App\Integrations\Fal;

use App\Data\Image\ImageModelParameterData;
use App\Data\Image\ImageSizeLimitsData;
use App\Enums\ImageParameter;
use App\Enums\MediaSourceFileField;
use App\Models\ImageModel;

/**
 * Разбор схемы входа модели изображений у провайдера. Приложение берёт из неё
 * только те параметры, которые умеет показать и оценить, их перечисления
 * допустимых значений и ограничения размера результата. Прочие параметры схемы
 * отбрасываются и в запрос не уходят: провайдер применяет к ним свои значения
 * по умолчанию.
 */
final class FalImageInputSchema
{
    public function __construct(private readonly FalSchemaProperties $properties) {}

    /**
     * Параметры генерации с допустимыми значениями.
     *
     * @return array<int, ImageModelParameterData>
     */
    public function parametersOf(mixed $schema): array
    {
        $properties = $this->properties->inputPropertiesOf($schema);
        $parameters = [];

        foreach (ImageParameter::cases() as $parameter) {
            if (! $parameter->isSelectable()) {
                continue;
            }

            $values = $this->allowedValues($properties[$parameter->value] ?? null);

            if ($values === []) {
                continue;
            }

            $parameters[] = new ImageModelParameterData(name: $parameter, values: $values);
        }

        return $parameters;
    }

    /**
     * Сколько изображений модель отдаёт за одну генерацию: верхняя граница
     * из схемы, но не больше предела приложения. Модель без такого параметра
     * отдаёт одно изображение.
     */
    public function maxImagesOf(mixed $schema): int
    {
        $property = $this->properties->inputPropertiesOf($schema)[ImageParameter::NumImages->value] ?? null;

        if (! is_array($property)) {
            return 1;
        }

        $maximum = $property['maximum'] ?? null;

        if (is_int($maximum) && $maximum >= 1) {
            return min($maximum, ImageModel::MAX_IMAGES_PER_GENERATION);
        }

        return 1;
    }

    /**
     * Ограничения размера результата из расширения схемы. Объявляет их
     * не каждая модель: их отсутствие — норма, а не признак неподдерживаемой
     * модели.
     */
    public function sizeLimitsOf(mixed $schema): ?ImageSizeLimitsData
    {
        $extension = $this->properties->extensionOf(
            $this->properties->inputPropertiesOf($schema)[ImageParameter::ImageSize->value] ?? null,
        );

        $limits = new ImageSizeLimitsData(
            minArea: $this->positiveOf($extension['min_area'] ?? null),
            maxArea: $this->positiveOf($extension['max_area'] ?? null),
            minWidth: $this->positiveOf($extension['min_width'] ?? null),
            maxWidth: $this->positiveOf($extension['max_width'] ?? null),
            minHeight: $this->positiveOf($extension['min_height'] ?? null),
            maxHeight: $this->positiveOf($extension['max_height'] ?? null),
            multipleOf: $this->positiveOf($extension['multiple_of'] ?? null),
        );

        return $limits->isEmpty() ? null : $limits;
    }

    /**
     * Как модель принимает исходное изображение: одним адресом или списком.
     * Модель изменения без такого поля приложению не подходит.
     */
    public function sourceImageFieldOf(mixed $schema): ?MediaSourceFileField
    {
        $properties = $this->properties->inputPropertiesOf($schema);

        foreach ([MediaSourceFileField::ImageUrl, MediaSourceFileField::ImageUrls] as $field) {
            if (array_key_exists(key: $field->value, array: $properties)) {
                return $field;
            }
        }

        return null;
    }

    /**
     * Положительная целая граница или `null`: ноль и отрицательное границей
     * не являются.
     */
    private function positiveOf(mixed $value): ?int
    {
        return is_int($value) && $value > 0 ? $value : null;
    }

    /**
     * Допустимые значения параметра.
     *
     * @return array<int, string>
     */
    private function allowedValues(mixed $property): array
    {
        $values = [];

        foreach ($this->properties->enumerationsOf($property) as $value) {
            if (is_string($value) && $value !== '' && ! in_array(needle: $value, haystack: $values, strict: true)) {
                $values[] = $value;
            }
        }

        return $values;
    }
}
