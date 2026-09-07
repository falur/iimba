<?php

declare(strict_types=1);

namespace App\Data\Image;

use Spatie\LaravelData\Data;

/**
 * Ограничения размера результата, объявленные моделью в схеме входа.
 * Провайдер нарушение ограничений ошибкой не считает и подгоняет размер сам,
 * поэтому они нужны не защите от отказа, а объявлению пользователю той же
 * цены, по которой он будет списан. Объявляет их не каждая модель: пустое
 * ограничение размер не меняет.
 */
final class ImageSizeLimitsData extends Data
{
    public function __construct(
        public ?int $minArea = null,
        public ?int $maxArea = null,
        public ?int $minWidth = null,
        public ?int $maxWidth = null,
        public ?int $minHeight = null,
        public ?int $maxHeight = null,
        public ?int $multipleOf = null,
    ) {}

    /**
     * Задаёт ли ограничение хоть одну границу: описание без единой границы
     * размер не меняет и в каталог не сохраняется.
     */
    public function isEmpty(): bool
    {
        return $this->minArea === null
            && $this->maxArea === null
            && $this->minWidth === null
            && $this->maxWidth === null
            && $this->minHeight === null
            && $this->maxHeight === null
            && $this->multipleOf === null;
    }
}
