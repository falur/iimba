<?php

declare(strict_types=1);

namespace App\Integrations\Fal;

use App\Data\Provider\MediaModelPriceData;
use App\Data\Provider\VideoModelCatalogData;
use App\Data\Provider\VideoModelDescriptionData;
use App\Enums\MediaSourceFileField;
use App\Enums\VideoGenerationMode;

/**
 * Сборка описаний моделей видео из метаданных, схемы входа и цен провайдера.
 * Формулы количества единиц здесь нет: её провайдер публикует только текстом,
 * и она приходит из настройки приложения.
 *
 * Модель не поддерживается, если приложение не знает её режим работы, если
 * режим требует исходного файла, а поля для него в схеме нет, или если
 * провайдер не отдал её цену за единицу: посчитать такую генерацию нечем.
 * Неподдерживаемое описание дальше не передаётся — его код возвращается
 * отдельным списком, чтобы синхронизация могла отключить ранее импортированную
 * запись, но новой не создавать.
 */
final class FalVideoModelCatalog
{
    public function __construct(private readonly FalVideoInputSchema $inputSchema) {}

    /**
     * @param  array<string, array<array-key, mixed>>  $items  модели провайдера по коду эндпоинта
     * @param  array<string, MediaModelPriceData>  $prices  цены провайдера по коду эндпоинта
     * @param  array<int, string>  $modelCodes  коды моделей перечня приложения
     */
    public function fromItems(array $items, array $prices, array $modelCodes): VideoModelCatalogData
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

            if (! $description instanceof VideoModelDescriptionData) {
                $unsupportedModelCodes[] = $modelCode;

                continue;
            }

            $descriptions[] = $description;
        }

        return VideoModelCatalogData::available(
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
    private function describe(string $modelCode, array $item, ?MediaModelPriceData $price): ?VideoModelDescriptionData
    {
        if (! $price instanceof MediaModelPriceData) {
            return null;
        }

        $metadata = $item['metadata'] ?? null;
        $metadata = is_array($metadata) ? $metadata : [];

        $mode = $this->modeOf($this->stringOf(item: $metadata, key: 'category'));

        if (! $mode instanceof VideoGenerationMode) {
            return null;
        }

        $schema = $this->schemaOf($item);
        $sourceFileField = $this->inputSchema->sourceFileFieldOf(schema: $schema, mode: $mode);

        if ($mode->requiresSourceFile() && ! $sourceFileField instanceof MediaSourceFileField) {
            return null;
        }

        return new VideoModelDescriptionData(
            modelCode: $modelCode,
            name: $this->stringOf(item: $metadata, key: 'display_name') ?? $modelCode,
            description: $this->stringOf(item: $metadata, key: 'description'),
            mode: $mode,
            parameters: $this->inputSchema->parametersOf($schema),
            isDeprecated: $this->isDeprecated($metadata),
            billingUnit: $price->billingUnit,
            unitPrice: $price->unitPrice,
            sourceFileField: $sourceFileField,
        );
    }

    /**
     * Режим работы из категории провайдера.
     */
    private function modeOf(?string $category): ?VideoGenerationMode
    {
        if ($category === null) {
            return null;
        }

        return match (str_replace(search: '_', replace: '-', subject: mb_strtolower($category))) {
            'text-to-video' => VideoGenerationMode::TextToVideo,
            'image-to-video' => VideoGenerationMode::ImageToVideo,
            'video-to-video' => VideoGenerationMode::VideoToVideo,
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
