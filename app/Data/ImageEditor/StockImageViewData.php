<?php

declare(strict_types=1);

namespace App\Data\ImageEditor;

use Spatie\LaravelData\Data;

/**
 * Картинка стоковой выдачи для вкладки: превью с его сторонами, адрес
 * страницы картинки у источника и имя автора. Стороны превью нужны кладке —
 * плитка держит пропорции до того, как картинка загрузится, — а страница
 * и автор показываются всегда: этого требуют правила источника.
 *
 * Адреса самого файла здесь нет: на холст встаёт копия в нашем хранилище,
 * и добавляется она по идентификатору картинки у источника.
 */
final class StockImageViewData extends Data
{
    public function __construct(
        public int $id,
        public string $previewUrl,
        public int $previewWidth,
        public int $previewHeight,
        public string $pageUrl,
        public string $authorName,
    ) {}
}
