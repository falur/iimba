<?php

declare(strict_types=1);

namespace App\Data\Provider;

use Spatie\LaravelData\Data;

/**
 * Файл результата: адрес для скачивания. Ни размера, ни длительности здесь
 * нет — провайдер возвращает их не от каждой модели и вправе вернуть не те,
 * которые заказаны, поэтому величины, входящие в цену, домен берёт сам.
 */
final class MediaFileData extends Data
{
    public function __construct(public string $url) {}
}
