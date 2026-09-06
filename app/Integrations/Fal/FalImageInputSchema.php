<?php

declare(strict_types=1);

namespace App\Integrations\Fal;

use App\Data\Image\ImageModelParameterData;
use App\Enums\ImageParameter;
use App\Enums\MediaSourceImageField;
use App\Models\ImageModel;

/**
 * Разбор схемы входа модели у провайдера. Приложение берёт из неё только те
 * параметры, которые умеет показать и оценить, и только их перечисления
 * допустимых значений. Прочие параметры схемы отбрасываются и в запрос
 * не уходят: провайдер применяет к ним свои значения по умолчанию.
 */
final class FalImageInputSchema
{
    /**
     * Параметры генерации с допустимыми значениями.
     *
     * @return array<int, ImageModelParameterData>
     */
    public function parametersOf(mixed $schema): array
    {
        $properties = $this->inputProperties($schema);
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
        $property = $this->inputProperties($schema)[ImageParameter::NumImages->value] ?? null;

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
     * Как модель принимает исходное изображение: одним адресом или списком.
     * Модель изменения без такого поля приложению не подходит.
     */
    public function sourceImageFieldOf(mixed $schema): ?MediaSourceImageField
    {
        $properties = $this->inputProperties($schema);

        foreach (MediaSourceImageField::cases() as $field) {
            if (array_key_exists(key: $field->value, array: $properties)) {
                return $field;
            }
        }

        return null;
    }

    /**
     * Свойства входа модели. Схема провайдера описывает и вход, и выход,
     * поэтому берутся свойства всех описаний входа: имя описания у разных
     * эндпоинтов своё, а искомые параметры — одни и те же.
     *
     * @return array<string, mixed>
     */
    private function inputProperties(mixed $schema): array
    {
        $properties = [];

        foreach ($this->schemasOf($schema) as $name => $definition) {
            if (! is_string($name) || ! str_contains(haystack: mb_strtolower($name), needle: 'input')) {
                continue;
            }

            if (! is_array($definition)) {
                continue;
            }

            $definitionProperties = $definition['properties'] ?? null;

            if (! is_array($definitionProperties)) {
                continue;
            }

            foreach ($definitionProperties as $property => $description) {
                if (is_string($property) && ! array_key_exists(key: $property, array: $properties)) {
                    $properties[$property] = $description;
                }
            }
        }

        return $properties;
    }

    /**
     * Описания схем из документа OpenAPI.
     *
     * @return array<array-key, mixed>
     */
    private function schemasOf(mixed $schema): array
    {
        if (! is_array($schema)) {
            return [];
        }

        $components = $schema['components'] ?? null;

        if (! is_array($components)) {
            return [];
        }

        $schemas = $components['schemas'] ?? null;

        return is_array($schemas) ? $schemas : [];
    }

    /**
     * Допустимые значения параметра. Провайдер описывает их перечислением —
     * иногда прямо в свойстве, иногда внутри одного из вариантов типа,
     * поэтому перечисления собираются по всему описанию свойства.
     *
     * @return array<int, string>
     */
    private function allowedValues(mixed $property): array
    {
        $values = [];

        foreach ($this->enumerations($property) as $value) {
            if (is_string($value) && $value !== '' && ! in_array(needle: $value, haystack: $values, strict: true)) {
                $values[] = $value;
            }
        }

        return $values;
    }

    /**
     * Значения всех перечислений внутри описания свойства.
     *
     * @return array<int, mixed>
     */
    private function enumerations(mixed $description): array
    {
        if (! is_array($description)) {
            return [];
        }

        $values = [];

        foreach ($description as $key => $value) {
            if ($key === 'enum' && is_array($value)) {
                $values = array_merge($values, array_values($value));

                continue;
            }

            if (is_array($value)) {
                $values = array_merge($values, $this->enumerations($value));
            }
        }

        return $values;
    }
}
