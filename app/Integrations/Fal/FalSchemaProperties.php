<?php

declare(strict_types=1);

namespace App\Integrations\Fal;

/**
 * Обход документа OpenAPI, которым провайдер описывает модель. Форма документа
 * у изображений и видео одна, различаются лишь искомые в нём параметры,
 * поэтому сам обход общий: свойства входа, перечисления допустимых значений,
 * объявленные типы и расширения провайдера.
 */
final class FalSchemaProperties
{
    /**
     * Свойства входа модели. Схема провайдера описывает и вход, и выход,
     * поэтому берутся свойства всех описаний входа: имя описания у разных
     * эндпоинтов своё, а искомые параметры — одни и те же.
     *
     * @return array<string, mixed>
     */
    public function inputPropertiesOf(mixed $schema): array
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
     * Значения всех перечислений внутри описания свойства. Провайдер описывает
     * их то прямо в свойстве, то внутри одного из вариантов типа, поэтому
     * перечисления собираются по всему описанию.
     *
     * @return array<int, mixed>
     */
    public function enumerationsOf(mixed $description): array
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
                $values = array_merge($values, $this->enumerationsOf($value));
            }
        }

        return $values;
    }

    /**
     * Объявлен ли у свойства такой тип. Тип бывает и прямо в свойстве,
     * и в одном из вариантов, поэтому он ищется по всему описанию.
     *
     * @param  array<array-key, mixed>  $description
     */
    public function hasType(array $description, string $type): bool
    {
        foreach ($description as $key => $value) {
            if ($key === 'type' && $value === $type) {
                return true;
            }

            if (is_array($value) && $this->hasType(description: $value, type: $type)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Поля расширения провайдера внутри описания свойства. Провайдер кладёт
     * его то прямо в свойство, то в один из вариантов типа, поэтому расширения
     * собираются по всему описанию.
     *
     * @return array<string, mixed>
     */
    public function extensionOf(mixed $description): array
    {
        if (! is_array($description)) {
            return [];
        }

        $extension = [];

        foreach ($description as $key => $value) {
            if (! is_array($value)) {
                continue;
            }

            foreach ($key === 'x-fal' ? $value : $this->extensionOf($value) as $field => $limit) {
                if (is_string($field)) {
                    $extension[$field] = $limit;
                }
            }
        }

        return $extension;
    }

    /**
     * Описание свойства с таким именем, найденное среди всех схем документа.
     * Вложенный объект провайдер описывает отдельной схемой и ссылается
     * на неё, поэтому по свойствам входа такое поле не найти.
     */
    public function nestedPropertyOf(mixed $schema, string $property): mixed
    {
        foreach ($this->schemasOf($schema) as $definition) {
            if (! is_array($definition)) {
                continue;
            }

            $properties = $definition['properties'] ?? null;

            if (is_array($properties) && array_key_exists(key: $property, array: $properties)) {
                return $properties[$property];
            }
        }

        return null;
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
}
