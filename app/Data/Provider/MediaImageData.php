<?php

declare(strict_types=1);

namespace App\Data\Provider;

use Spatie\LaravelData\Data;

/**
 * Изображение результата: адрес для скачивания. Размера здесь нет — провайдер
 * возвращает его не от каждой модели и вправе вернуть не тот, который заказан,
 * поэтому фактический размер читается из самих скачанных байтов.
 */
final class MediaImageData extends Data
{
    public function __construct(public string $url) {}
}
