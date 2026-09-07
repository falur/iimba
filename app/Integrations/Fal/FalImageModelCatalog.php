<?php

declare(strict_types=1);

namespace App\Integrations\Fal;

use App\Data\Provider\ImageModelCatalogData;
use App\Data\Provider\ImageModelDescriptionData;
use App\Data\Provider\MediaModelPriceData;
use App\Enums\ImageGenerationMode;
use App\Enums\MediaSourceImageField;

/**
 * Сборка описаний моделей изображений из метаданных, схемы входа и цен
 * провайдера. Формулы количества единиц здесь нет: её провайдер публикует
 * только текстом, и она приходит из настройки приложения.
 *
 * Модель не поддерживается, если приложение не знает её режим работы, если
 * модель изменения не принимает исходное изображение известным полем или если
 * провайдер не отдал её цену за единицу: посчитать такую генерацию нечем.
 * Неподдерживаемое описание дальше не передаётся — его код возвращается
 * отдельным списком, чтобы синхронизация могла отключить ранее импортированную
 * запись, но новой не создавать.
 */
final class FalImageModelCatalog
{
    public function __construct(private readonly FalImageInputSchema $inputSchema) {}

    /**
     * @param  array<string, array<array-key, mixed>>  $items  модели провайдера по коду эндпоинта
     * @param  array<string, MediaModelPriceData>  $prices  цены провайдера по коду эндпоинта
     * @param  array<int, string>  $modelCodes  коды моделей перечня приложения
     */
    public function fromItems(array $items, array $prices, array $modelCodes): ImageModelCatalogData
    {
        $descriptions = [];
        $missingModelCodes = [];
        $unsupportedModelCodes = [];

        foreach ($modelCodes as $modelCode) {
            if (! array_key_exists(key: $modelCode, array: $items)) {
                $missingModelCodes[] = $modelCode;

                continue;
            }

            $description = $this->describe(
                modelCode: $modelCode,
                item: $items[$modelCode],
                price: $prices[$modelCode] ?? null,
            );

            if (! $description instanceof ImageModelDescriptionData) {
                $unsupportedModelCodes[] = $modelCode;

                continue;
            }

            $descriptions[] = $description;
        }

        return ImageModelCatalogData::available(
            descriptions: $descriptions,
            missingModelCodes: $missingModelCodes,
            unsupportedModelCodes: $unsupportedModelCodes,
        );
    }

    /**
     * Описание модели или `null`, если приложение её не поддерживает.
     *
     * @param  array<array-key, mixed>  $item
     */
    private function describe(string $modelCode, array $item, ?MediaModelPriceData $price): ?ImageModelDescriptionData
    {
        if (! $price instanceof MediaModelPriceData) {
            return null;
        }

        $metadata = $item['metadata'] ?? null;
        $metadata = is_array($metadata) ? $metadata : [];

        $mode = $this->modeOf($this->stringOf(item: $metadata, key: 'category'));

        if (! $mode instanceof ImageGenerationMode) {
            return null;
        }

        $schema = $this->schemaOf($item);
        $sourceImageField = $this->inputSchema->sourceImageFieldOf($schema);

        if ($mode->requiresSourceImage() && ! $sourceImageField instanceof MediaSourceImageField) {
            return null;
        }

        return new ImageModelDescriptionData(
            modelCode: $modelCode,
            name: $this->stringOf(item: $metadata, key: 'display_name') ?? $modelCode,
            description: $this->stringOf(item: $metadata, key: 'description'),
            mode: $mode,
            maxImages: $this->inputSchema->maxImagesOf($schema),
            parameters: $this->inputSchema->parametersOf($schema),
            isDeprecated: $this->isDeprecated($metadata),
            billingUnit: $price->billingUnit,
            unitPrice: $price->unitPrice,
            sourceImageField: $sourceImageField,
            sizeLimits: $this->inputSchema->sizeLimitsOf($schema),
        );
    }

    /**
     * Режим работы из категории провайдера.
     */
    private function modeOf(?string $category): ?ImageGenerationMode
    {
        if ($category === null) {
            return null;
        }

        return match (str_replace(search: '_', replace: '-', subject: mb_strtolower($category))) {
            'text-to-image' => ImageGenerationMode::TextToImage,
            'image-to-image' => ImageGenerationMode::ImageEdit,
            default => null,
        };
    }

    /**
     * Схема входа модели из ответа метаданных.
     *
     * @param  array<array-key, mixed>  $item
     */
    private function schemaOf(array $item): mixed
    {
        foreach (['openapi', 'openapi-3.0', 'schema'] as $key) {
            $schema = $item[$key] ?? null;

            if (is_array($schema)) {
                return $schema;
            }
        }

        return null;
    }

    /**
     * @param  array<array-key, mixed>  $metadata
     */
    private function isDeprecated(array $metadata): bool
    {
        $status = $this->stringOf(item: $metadata, key: 'status');

        return $status !== null && mb_strtolower($status) === 'deprecated';
    }

    /**
     * @param  array<array-key, mixed>  $item
     */
    private function stringOf(array $item, string $key): ?string
    {
        $value = $item[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
