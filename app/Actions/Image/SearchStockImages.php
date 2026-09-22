<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Data\ImageEditor\StockImagePageData;
use App\Data\ImageEditor\StockImagePageRequestData;
use App\Data\ImageEditor\StockImageViewData;
use App\Data\Provider\StockImageData;
use App\Data\Provider\StockImagePageData as ProviderStockImagePageData;
use App\Integrations\Contracts\StockImageProvider;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Страница стоковой выдачи для вкладки редактора. Своих правил поиска
 * операция не заводит: кэш, окно частоты обращений и разбор ответа живут
 * в источнике, а здесь ответ источника переводится в форму вкладки —
 * с причиной отказа словами вместо пустой плитки.
 */
final class SearchStockImages
{
    use AsAction;

    public function __construct(private readonly StockImageProvider $stockImageProvider) {}

    public function handle(StockImagePageRequestData $request): StockImagePageData
    {
        $page = $this->stockImageProvider->searchImages(
            type: $request->type,
            query: $request->query,
            order: $request->order,
            page: $request->page,
        );

        if (! $page->isAvailable) {
            return new StockImagePageData(
                images: [],
                nextPage: null,
                refusalMessage: $page->failureReason?->label(),
            );
        }

        return new StockImagePageData(
            images: $this->images($page),
            nextPage: $page->nextPage,
            refusalMessage: null,
        );
    }

    /**
     * @return array<int, StockImageViewData>
     */
    private function images(ProviderStockImagePageData $page): array
    {
        return array_map(
            callback: static fn (StockImageData $image): StockImageViewData => new StockImageViewData(
                id: $image->id,
                previewUrl: $image->previewUrl,
                previewWidth: $image->previewWidth,
                previewHeight: $image->previewHeight,
                pageUrl: $image->pageUrl,
                authorName: $image->authorName,
            ),
            array: $page->images,
        );
    }
}
