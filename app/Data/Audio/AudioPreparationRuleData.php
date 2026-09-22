<?php

declare(strict_types=1);

namespace App\Data\Audio;

use Spatie\LaravelData\Data;

/**
 * Подготовительная ступень двухступенчатой аудио-модели: отдельный эндпоинт
 * провайдера, который превращает загруженный образец в слепок голоса, и своя
 * формула количества единиц для него.
 *
 * Ступень принадлежит той же генерации, что и основная, и своей записи
 * каталога не имеет: слепок голоса приложение не хранит, а объявленная цена
 * модели — сумма цен обеих ступеней.
 */
final class AudioPreparationRuleData extends Data
{
    /**
     * @param  string  $modelCode  код подготовительного эндпоинта у провайдера
     * @param  AudioPriceRuleData  $priceRule  формула количества единиц этой ступени
     */
    public function __construct(
        public string $modelCode,
        public AudioPriceRuleData $priceRule,
    ) {}
}
