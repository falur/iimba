<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Как модель провайдера принимает исходное изображение: одним адресом
 * или списком адресов. Форма поля читается из схемы входа модели и хранится
 * в каталоге: без неё запрос на изменение изображения провайдер не примет.
 */
enum MediaSourceImageField: string
{
    /** Одно изображение: поле `image_url`. */
    case Single = 'image_url';

    /** Список изображений: поле `image_urls`. */
    case Multiple = 'image_urls';
}
