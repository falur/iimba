<?php

declare(strict_types=1);

namespace App\Actions\Audio;

use App\Data\Audio\AudioPriceRuleData;
use App\Data\Billing\BillingUnitsData;
use App\Models\AudioModel;
use App\Support\ApplicationSettings;
use App\Support\AudioPricing;
use App\Support\MediaPricing;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Примерная цена одной генерации аудио при введённых данных. Она не хранится,
 * а вычисляется: цену за единицу тарификации даёт провайдер, а количество
 * единиц — формула модели по длине введённого текста и заказанной
 * длительности. Модель, число единиц которой вывести нечем, цену объявить
 * не может.
 */
final class EstimateAudioGenerationPrice
{
    use AsAction;

    public function __construct(private readonly ApplicationSettings $settings) {}

    /**
     * Цена в копейках или `null`, если посчитать её нельзя.
     *
     * @param  int  $promptCharacters  длина введённого текста в знаках
     * @param  int|null  $durationSeconds  заказанная длительность, если модель её предлагает
     */
    public function handle(AudioModel $audioModel, int $promptCharacters, ?int $durationSeconds): ?int
    {
        $rule = $audioModel->price_rule;
        $unitPrice = $audioModel->unitPrice();

        if (! $rule instanceof AudioPriceRuleData || $unitPrice === null) {
            return null;
        }

        $units = AudioPricing::units(
            rule: $rule,
            promptCharacters: $promptCharacters,
            durationSeconds: $durationSeconds,
        );

        if (! $units instanceof BillingUnitsData) {
            return null;
        }

        return MediaPricing::amount(
            costThousandths: MediaPricing::costThousandths(units: $units, unitPrice: $unitPrice),
            markupPercent: $audioModel->markupPercent($this->settings->defaultMarkupPercent()),
        );
    }
}
