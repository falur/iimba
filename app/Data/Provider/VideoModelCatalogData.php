<?php

declare(strict_types=1);

namespace App\Data\Provider;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Ответ провайдера на запрос описаний моделей видео. Недоступность провайдера
 * возвращается признаком, а не исключением: каталог должен остаться
 * на последних известных данных. Неподдерживаемые коды приходят отдельно
 * от отсутствующих: по ним синхронизация отключает ранее импортированную
 * запись, но новой не создаёт.
 */
final class VideoModelCatalogData extends Data
{
    /**
     * @param  array<int, VideoModelDescriptionData>  $descriptions  описания поддерживаемых кодов перечня
     * @param  array<int, string>  $missingModelCodes  коды перечня, которых у провайдера нет
     * @param  array<int, string>  $unsupportedModelCodes  коды перечня, которые приложение считать не умеет
     */
    public function __construct(
        public bool $isAvailable,
        #[DataCollectionOf(VideoModelDescriptionData::class)]
        public array $descriptions,
        public array $missingModelCodes,
        public array $unsupportedModelCodes,
    ) {}

    /**
     * @param  array<int, VideoModelDescriptionData>  $descriptions
     * @param  array<int, string>  $missingModelCodes
     * @param  array<int, string>  $unsupportedModelCodes
     */
    public static function available(array $descriptions, array $missingModelCodes, array $unsupportedModelCodes): self
    {
        return new self(
            isAvailable: true,
            descriptions: $descriptions,
            missingModelCodes: $missingModelCodes,
            unsupportedModelCodes: $unsupportedModelCodes,
        );
    }

    /**
     * Провайдер не ответил: каталог остаётся на прежних данных.
     */
    public static function unavailable(): self
    {
        return new self(isAvailable: false, descriptions: [], missingModelCodes: [], unsupportedModelCodes: []);
    }
}
