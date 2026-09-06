<?php

declare(strict_types=1);

namespace App\Integrations\OpenRouter;

use App\Data\Provider\ChatModelCatalogData;
use App\Data\Provider\ChatModelDescriptionData;

/**
 * Разбор общего каталога провайдера. Отбирает по перечню приложения только те
 * модели, которые отдают текстовый ответ и имеют пригодные цены, и приводит
 * цены к нашей единице. Остальное провайдер отдаёт зря — оно отбрасывается здесь.
 */
final class OpenRouterChatModelCatalog
{
    public function __construct(private readonly OpenRouterPriceConverter $priceConverter) {}

    /**
     * @param  array<int, string>  $modelCodes  коды моделей перечня приложения
     */
    public function fromPayload(mixed $payload, array $modelCodes): ChatModelCatalogData
    {
        $descriptions = [];
        $foundModelCodes = [];

        foreach ($this->itemsOf($payload) as $item) {
            $description = $this->descriptionOf(item: $item, modelCodes: $modelCodes);

            if (! $description instanceof ChatModelDescriptionData) {
                continue;
            }

            $descriptions[] = $description;
            $foundModelCodes[] = $description->modelCode;
        }

        return ChatModelCatalogData::available(
            descriptions: $descriptions,
            missingModelCodes: array_values(array_diff($modelCodes, $foundModelCodes)),
        );
    }

    /**
     * Элементы каталога из тела ответа. Непонятное тело — пустой каталог.
     *
     * @return array<int, mixed>
     */
    private function itemsOf(mixed $payload): array
    {
        if (! is_array($payload)) {
            return [];
        }

        $items = $payload['data'] ?? null;

        return is_array($items) ? array_values($items) : [];
    }

    /**
     * @param  array<int, string>  $modelCodes
     */
    private function descriptionOf(mixed $item, array $modelCodes): ?ChatModelDescriptionData
    {
        if (! is_array($item)) {
            return null;
        }

        $modelCode = $this->stringOf(item: $item, key: 'id');

        if ($modelCode === null || ! in_array(needle: $modelCode, haystack: $modelCodes, strict: true)) {
            return null;
        }

        if (! $this->producesText($item)) {
            return null;
        }

        $contextLength = $this->contextLengthOf($item);
        $inputPrice = $this->priceOf(item: $item, key: 'prompt');
        $outputPrice = $this->priceOf(item: $item, key: 'completion');

        if ($contextLength === null || $inputPrice === null || $outputPrice === null) {
            return null;
        }

        return ChatModelDescriptionData::validateAndCreate([
            'modelCode' => $modelCode,
            'name' => $this->stringOf(item: $item, key: 'name') ?? $modelCode,
            'description' => $this->stringOf(item: $item, key: 'description'),
            'contextLength' => $contextLength,
            'inputPricePerMillionTokens' => $inputPrice,
            'outputPricePerMillionTokens' => $outputPrice,
            'isDeprecated' => $this->isDeprecated($item),
        ]);
    }

    /**
     * Модель годится, только если отдаёт текст: изображения и звук
     * этому контракту не подходят.
     *
     * @param  array<array-key, mixed>  $item
     */
    private function producesText(array $item): bool
    {
        $architecture = $item['architecture'] ?? null;

        if (! is_array($architecture)) {
            return false;
        }

        $outputModalities = $architecture['output_modalities'] ?? null;

        if (is_array($outputModalities)) {
            return in_array(needle: 'text', haystack: $outputModalities, strict: true);
        }

        $modality = $architecture['modality'] ?? null;

        return is_string($modality) && str_ends_with(haystack: $modality, needle: 'text');
    }

    /**
     * @param  array<array-key, mixed>  $item
     */
    private function contextLengthOf(array $item): ?int
    {
        $contextLength = $item['context_length'] ?? null;

        if (is_int($contextLength) && $contextLength > 0) {
            return $contextLength;
        }

        if (is_string($contextLength) && ctype_digit($contextLength) && (int) $contextLength > 0) {
            return (int) $contextLength;
        }

        return null;
    }

    /**
     * @param  array<array-key, mixed>  $item
     */
    private function priceOf(array $item, string $key): ?int
    {
        $pricing = $item['pricing'] ?? null;

        if (! is_array($pricing)) {
            return null;
        }

        $price = $pricing[$key] ?? null;

        if (is_int($price)) {
            $price = (string) $price;
        }

        if (! is_string($price)) {
            return null;
        }

        return $this->priceConverter->toThousandthsOfKopeckPerMillionTokens($price);
    }

    /**
     * @param  array<array-key, mixed>  $item
     */
    private function isDeprecated(array $item): bool
    {
        $deprecated = $item['deprecated'] ?? null;

        if (is_bool($deprecated)) {
            return $deprecated;
        }

        return is_string($deprecated) && $deprecated !== '';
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
