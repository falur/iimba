<?php

declare(strict_types=1);

namespace App\Data\Provider;

use App\Enums\MediaSourceFileField;
use Spatie\LaravelData\Data;

/**
 * Подготовительная ступень запроса: отдельное обращение к провайдеру, чей
 * результат подставляется значением в основное. Так устроена озвучка
 * голосом с образца у части моделей: первое обращение превращает запись
 * в слепок голоса, второе озвучивает им текст.
 *
 * Ступень описывается запросом, а не выводится слоем интеграций: знание
 * о том, какие модели двухступенчатые, принадлежит каталогу. Промежуточное
 * значение слой никуда не сохраняет и наружу не отдаёт — оно живёт ровно
 * до второго обращения.
 */
final class MediaPreparationStepData extends Data
{
    /**
     * @param  string  $modelCode  код подготовительного эндпоинта у провайдера
     * @param  MediaSourceFileField  $sourceFileField  поле, которым ступень принимает исходный файл
     * @param  string  $resultField  поле основного запроса, которым в него подставляется результат ступени
     */
    public function __construct(
        public string $modelCode,
        public MediaSourceFileField $sourceFileField,
        public string $resultField,
    ) {}
}
