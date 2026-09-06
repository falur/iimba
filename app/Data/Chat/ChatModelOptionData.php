<?php

declare(strict_types=1);

namespace App\Data\Chat;

use Spatie\LaravelData\Data;

/**
 * Модель в выборе пользователя: название, описание и две цены за 1000 токенов
 * с учётом наценки. Себестоимость провайдера, код модели и размер наценки
 * пользователю не показываются.
 */
final class ChatModelOptionData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $description,
        public int $inputPricePer1000Tokens,
        public int $outputPricePer1000Tokens,
        public int $contextLength,
    ) {}
}
