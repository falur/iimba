<?php

declare(strict_types=1);

namespace App\Integrations\Fal;

use App\Data\Provider\MediaModelPriceData;

/**
 * Метаданные и цены одной порции кодов эндпоинтов. Провайдер отдаёт их
 * двумя разными запросами платформенного API, а сборка описаний нужна обоим
 * доменам, поэтому они переносятся вместе и в сыром виде: разбирает их
 * сборщик описаний своего домена.
 */
final class FalCatalogBatch
{
    /**
     * @param  array<string, array<array-key, mixed>>  $items  модели провайдера по коду эндпоинта
     * @param  array<string, MediaModelPriceData>  $prices  цены провайдера по коду эндпоинта
     */
    public function __construct(
        public array $items,
        public array $prices,
    ) {}
}
