<?php

declare(strict_types=1);

namespace App\Data\Provider;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Ответ провайдера на запрос описаний чат-моделей. Недоступность провайдера
 * возвращается признаком, а не исключением: каталог должен остаться
 * на последних известных данных.
 */
final class ChatModelCatalogData extends Data
{
    /**
     * @param  array<int, ChatModelDescriptionData>  $descriptions  описания найденных кодов перечня
     * @param  array<int, string>  $missingModelCodes  коды перечня, которых у провайдера нет
     */
    public function __construct(
        public bool $isAvailable,
        #[DataCollectionOf(ChatModelDescriptionData::class)]
        public array $descriptions,
        public array $missingModelCodes,
    ) {}

    /**
     * @param  array<int, ChatModelDescriptionData>  $descriptions
     * @param  array<int, string>  $missingModelCodes
     */
    public static function available(array $descriptions, array $missingModelCodes): self
    {
        return new self(isAvailable: true, descriptions: $descriptions, missingModelCodes: $missingModelCodes);
    }

    /**
     * Провайдер не ответил: ни одного описания и ни одного пропавшего кода.
     */
    public static function unavailable(): self
    {
        return new self(isAvailable: false, descriptions: [], missingModelCodes: []);
    }
}
