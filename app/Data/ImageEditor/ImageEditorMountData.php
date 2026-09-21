<?php

declare(strict_types=1);

namespace App\Data\ImageEditor;

use App\Enums\ImageEditorPlugin;
use Spatie\LaravelData\Data;

/**
 * Настройки монтирования редактора: чем он будет укомплектован и с чего
 * начинает документ. Страница отдаёт их контейнеру data-атрибутом, а скрипт
 * раздела читает оттуда и передаёт в `createEditor`.
 */
final class ImageEditorMountData extends Data
{
    /**
     * @param  array<int, ImageEditorPlugin>  $plugins  состав плагинов редактора
     * @param  ImageGenerationImageData|null  $sourceImage  изображение, с которого начинается документ
     * @param  string|null  $newProjectName  имя проекта, который нужно завести из этого документа
     */
    public function __construct(
        public array $plugins,
        public ?ImageGenerationImageData $sourceImage,
        public ?string $newProjectName,
    ) {}
}
