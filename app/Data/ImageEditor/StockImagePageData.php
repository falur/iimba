<?php

declare(strict_types=1);

namespace App\Data\ImageEditor;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Страница стоковой выдачи для вкладки. Постраничность номерная: выдача
 * источника при одном и том же запросе не сдвигается, а кнопка «Показать
 * ещё» дочитывает следующую страницу.
 *
 * Пустой номер следующей страницы означает конец выдачи. Отказ приходит
 * причиной словами и успешным ответом: плитка объясняет его пользователю
 * и оставляет уже показанное на месте.
 */
final class StockImagePageData extends Data
{
    /**
     * @param  array<int, StockImageViewData>  $images  картинки страницы в порядке источника
     */
    public function __construct(
        #[DataCollectionOf(StockImageViewData::class)]
        public array $images,
        public ?int $nextPage,
        public ?string $refusalMessage,
    ) {}
}
