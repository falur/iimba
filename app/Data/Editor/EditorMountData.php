<?php

declare(strict_types=1);

namespace App\Data\Editor;

use App\Enums\EditorPluginName;
use Spatie\LaravelData\Data;

/**
 * Настройки монтирования редактора: состав плагинов и, если раздел открыт
 * с готовой генерацией, её изображение. Больше приложение редактору о себе
 * ничего не сообщает — остальное он берёт через адаптер.
 */
final class EditorMountData extends Data
{
    /**
     * @param  array<int, EditorPluginName>  $plugins  состав плагинов редактора
     */
    public function __construct(
        public array $plugins,
        public ?EditorSourceImageData $sourceImage,
    ) {}
}
