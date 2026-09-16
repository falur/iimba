<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\Image\ImageGenerationStartResultData;
use App\Enums\MediaGenerationRefusalReason;

/**
 * Причина отказа в запуске генерации изображения словами пользователя: что произошло
 * и что с этим делать. Формулировка одна на все точки входа — раздел изображений
 * и JSON-контур редактора отвечают одинаково.
 */
final class ImageGenerationRefusal
{
    public static function message(ImageGenerationStartResultData $result): string
    {
        return match ($result->refusalReason) {
            MediaGenerationRefusalReason::ModelUnavailable => 'Модель больше не принимает запросы. Выберите другую.',
            MediaGenerationRefusalReason::ConcurrencyLimit => sprintf(
                'Одновременно выполняется %d генерации. Дождитесь окончания хотя бы одной.',
                $result->pendingCount,
            ),
            MediaGenerationRefusalReason::InsufficientFunds => sprintf(
                'Не хватает %s на балансе. Пополните баланс и повторите запуск.',
                Money::format($result->shortfallAmount),
            ),
            MediaGenerationRefusalReason::SourceFileMissing => 'Добавьте исходное изображение: загрузите файл или выберите готовую генерацию.',
            null => 'Генерация не запущена. Попробуйте ещё раз.',
        };
    }
}
