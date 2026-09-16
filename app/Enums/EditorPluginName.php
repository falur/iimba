<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Плагин редактора изображений. Состав плагинов страница передаёт браузеру
 * настройками монтирования: присутствие имени в списке включает возможность.
 */
enum EditorPluginName: string
{
    case CanvasSize = 'canvas_size';
    case Layers = 'layers';
    case Image = 'image';
    case Text = 'text';
    case Export = 'export';
    case Generations = 'generations';
}
