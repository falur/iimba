<?php

declare(strict_types=1);

namespace App\Http\Controllers\ImageEditor;

use App\Actions\Image\SearchStockImages;
use App\Data\ImageEditor\StockImagePageData;
use App\Data\ImageEditor\StockImagePageRequestData;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * Страница стоковой выдачи для вкладки «Pixabay». Недоступность источника
 * и исчерпанный предел его частоты приходят причиной словами в обычном
 * ответе: плитка объясняет их пользователю и оставляет уже показанное
 * на месте.
 */
final class StockImageListController extends Controller
{
    public function __invoke(Request $request, SearchStockImages $searchStockImages): StockImagePageData
    {
        return $searchStockImages->handle(StockImagePageRequestData::validateAndCreate($request));
    }
}
