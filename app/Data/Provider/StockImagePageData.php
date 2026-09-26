<?php

declare(strict_types=1);

namespace App\Data\Provider;

use App\Enums\StockImageFailureReason;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Страница стоковой выдачи: картинки, номер следующей страницы и признак
 * успеха. Отказ приходит причиной, а не исключением: пользователю нужно
 * объяснить, почему плитка не наполнилась, а прежнюю выдачу редактор
 * оставляет на месте.
 *
 * Пустой номер следующей страницы означает конец выдачи — либо картинок
 * больше нет, либо достигнут предел доступных результатов провайдера.
 */
final class StockImagePageData extends Data
{
    /**
     * @param  array<int, StockImageData>  $images  картинки страницы в порядке провайдера
     */
    public function __construct(
        #[DataCollectionOf(StockImageData::class)]
        public array $images,
        public ?int $nextPage,
        public bool $isAvailable = true,
        public ?StockImageFailureReason $failureReason = null,
    ) {}

    /**
     * @param  array<int, StockImageData>  $images
     */
    public static function found(array $images, ?int $nextPage): self
    {
        return new self(images: $images, nextPage: $nextPage);
    }

    public static function failed(StockImageFailureReason $reason): self
    {
        return new self(images: [], nextPage: null, isAvailable: false, failureReason: $reason);
    }
}
