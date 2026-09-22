<?php

declare(strict_types=1);

namespace App\Integrations\Fal;

use App\Data\Provider\AudioModelCatalogData;
use App\Data\Provider\AudioModelDescriptionData;
use App\Data\Provider\MediaModelPriceData;
use App\Enums\MediaSourceFileField;

/**
 * Сборка описаний аудио-моделей из метаданных, схемы входа и цен провайдера.
 * Ни вида, ни формулы количества единиц здесь нет: категория провайдера виды
 * не различает, а формулу он публикует только текстом — то и другое приходит
 * из перечня приложения.
 *
 * Модель не поддерживается, если провайдер не отдал её цену за единицу или
 * если в её схеме нет ни поля основного текста, ни поля записи: без цены
 * генерацию не посчитать, а без обоих полей — не собрать запрос. Какое
 * из двух полей обязательно этой модели, решает синхронизация: она знает
 * вид, а слой интеграций — нет. Неподдерживаемое описание дальше
 * не передаётся — его код возвращается отдельным списком, чтобы синхронизация
 * могла отключить ранее импортированную запись, но новой не создавать.
 */
final class FalAudioModelCatalog
{
    public function __construct(private readonly FalAudioInputSchema $inputSchema) {}

    /**
     * @param  array<string, array<array-key, mixed>>  $items  модели провайдера по коду эндпоинта
     * @param  array<string, MediaModelPriceData>  $prices  цены провайдера по коду эндпоинта
     * @param  array<int, string>  $modelCodes  коды моделей перечня приложения
     */
    public function fromItems(array $items, array $prices, array $modelCodes): AudioModelCatalogData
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

            if (! $description instanceof AudioModelDescriptionData) {
                $unsupportedModelCodes[] = $modelCode;

                continue;
            }

            $descriptions[] = $description;
        }

        return AudioModelCatalogData::available(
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
    private function describe(string $modelCode, array $item, ?MediaModelPriceData $price): ?AudioModelDescriptionData
    {
        if (! $price instanceof MediaModelPriceData) {
            return null;
        }

        $schema = $this->schemaOf($item);
        $promptField = $this->inputSchema->promptFieldOf($schema);
        $sourceFileField = $this->inputSchema->sourceFileFieldOf($schema);

        if ($promptField === null && ! $sourceFileField instanceof MediaSourceFileField) {
            return null;
        }

        $metadata = $item['metadata'] ?? null;
        $metadata = is_array($metadata) ? $metadata : [];

        $voiceField = $this->inputSchema->voiceFieldOf($schema);
        $durationField = $this->inputSchema->durationFieldOf($schema);
        $rangeForm = $this->inputSchema->rangeFormOf($schema);

        return new AudioModelDescriptionData(
            modelCode: $modelCode,
            name: $this->stringOf(item: $metadata, key: 'display_name') ?? $modelCode,
            description: $this->stringOf(item: $metadata, key: 'description'),
            isDeprecated: $this->isDeprecated($metadata),
            billingUnit: $price->billingUnit,
            unitPrice: $price->unitPrice,
            promptField: $promptField,
            sourceFileField: $sourceFileField,
            preparationResultField: $this->inputSchema->preparationResultFieldOf($schema),
            rangeForm: $rangeForm,
            rangeStartField: $rangeForm === null
                ? null
                : $this->inputSchema->rangeFieldOf(schema: $schema, form: $rangeForm, isStart: true),
            rangeEndField: $rangeForm === null
                ? null
                : $this->inputSchema->rangeFieldOf(schema: $schema, form: $rangeForm, isStart: false),
            lyricsField: $this->inputSchema->lyricsFieldOf($schema),
            voiceField: $voiceField,
            durationField: $durationField,
            durationUnit: $durationField === null ? null : $this->inputSchema->durationUnitOf($durationField),
            durationMin: $durationField === null
                ? null
                : $this->inputSchema->durationMinOf(schema: $schema, durationField: $durationField),
            durationMax: $durationField === null
                ? null
                : $this->inputSchema->durationMaxOf(schema: $schema, durationField: $durationField),
            maxPromptCharacters: $promptField === null
                ? null
                : $this->inputSchema->maxPromptCharactersOf(schema: $schema, promptField: $promptField),
            voices: $voiceField === null
                ? []
                : $this->inputSchema->voicesOf(schema: $schema, voiceField: $voiceField),
        );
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
