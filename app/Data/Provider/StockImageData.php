<?php

declare(strict_types=1);

namespace App\Data\Provider;

use Spatie\LaravelData\Data;

/**
 * Картинка стоковой выдачи: её идентификатор у провайдера, адрес превью
 * с его сторонами, адрес страницы картинки и имя автора. Стороны превью
 * нужны плитке: она выкладывается кладкой и держит пропорции до того,
 * как картинка загрузится.
 *
 * Адреса самого файла здесь нет: скачивает его провайдер сам по тому адресу,
 * который получил ответом по идентификатору, — адрес из браузера наружу
 * не передаётся.
 */
final class StockImageData extends Data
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
