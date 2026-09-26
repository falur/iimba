<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Вид генерации медиа. Домены изображений, видео и аудио симметричны и делят
 * общую обработку — блокировку завершения, отметку присмотра и сторожа, —
 * поэтому им нужен способ назвать себя там, где путь один на всех.
 */
enum MediaGenerationKind: string
{
    case Image = 'image';

    case Video = 'video';

    case Audio = 'audio';
}
