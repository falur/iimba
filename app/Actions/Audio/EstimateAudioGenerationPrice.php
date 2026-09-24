<?php

declare(strict_types=1);

namespace App\Actions\Audio;

use App\Data\Audio\AudioPriceRuleData;
use App\Models\AudioModel;
use App\Support\ApplicationSettings;
use App\Support\AudioPricing;
use App\Support\MediaPricing;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Примерная цена одной генерации аудио при введённых данных. Она не хранится,
 * а вычисляется: цену за единицу тарификации даёт провайдер, а количество
 * единиц — формула модели по длине введённого текста и длительности. Модель,
 * число единиц которой вывести нечем, цену объявить не может.
 *
 * У двухступенчатой модели цена складывается из обеих ступеней: подготовка
 * берётся за сам снимок голоса, озвучка — по длине текста. Длина образца
 * на цену не влияет: за подготовку провайдер берёт одну единицу на любой
 * образец. Пользователю ступени показываются одной суммой: генерация
 * всё равно одна.
 */
final class EstimateAudioGenerationPrice
{
    use AsAction;

    public function __construct(private readonly ApplicationSettings $settings) {}

    /**
     * Цена в копейках или `null`, если посчитать её нельзя.
     *
     * @param  int  $promptCharacters  длина введённого текста в знаках
     * @param  int|null  $durationSeconds  длительность: заказанная либо прочитанная из исходного файла
     */
    public function handle(AudioModel $audioModel, int $promptCharacters, ?int $durationSeconds): ?int
    {
        $rule = $audioModel->price_rule;
        $unitPrice = $audioModel->unitPrice();

        if (! $rule instanceof AudioPriceRuleData || $unitPrice === null) {
            return null;
        }

        $costThousandths = AudioPricing::costThousandths(
            rule: $rule,
            unitPrice: $unitPrice,
            preparationRule: $audioModel->preparation_price_rule,
            preparationUnitPrice: $audioModel->preparationUnitPrice(),
            promptCharacters: $promptCharacters,
            durationSeconds: $durationSeconds,
        );

        if ($costThousandths === null) {
            return null;
        }

        return MediaPricing::amount(
            costThousandths: $costThousandths,
            markupPercent: $audioModel->markupPercent($this->settings->defaultMarkupPercent()),
        );
    }
}
