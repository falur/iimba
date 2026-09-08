<?php

declare(strict_types=1);

namespace App\Actions\Video;

use App\Data\Billing\BillingUnitsData;
use App\Data\Video\VideoGenerationParameterData;
use App\Data\Video\VideoPriceRuleData;
use App\Models\VideoModel;
use App\Support\ApplicationSettings;
use App\Support\MediaPricing;
use App\Support\VideoPricing;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Примерная цена одной генерации видео при выбранных параметрах. Она
 * не хранится, а вычисляется: цену за единицу тарификации даёт провайдер,
 * а количество единиц — формула модели по заказанной длительности и выбранным
 * настройкам. Модель, число единиц которой из параметров не выводится, цену
 * объявить не может.
 */
final class EstimateVideoGenerationPrice
{
    use AsAction;

    public function __construct(private readonly ApplicationSettings $settings) {}

    /**
     * Цена в копейках или `null`, если посчитать её нельзя.
     *
     * @param  array<int, VideoGenerationParameterData>  $parameters  выбранные значения параметров
     * @param  int  $durationSeconds  заказанная длительность ролика
     */
    public function handle(VideoModel $videoModel, array $parameters, int $durationSeconds): ?int
    {
        $rule = $videoModel->price_rule;
        $unitPrice = $videoModel->unitPrice();

        if (! $rule instanceof VideoPriceRuleData || $unitPrice === null) {
            return null;
        }

        $units = VideoPricing::units(
            rule: $rule,
            durationSeconds: $durationSeconds,
            parameters: $parameters,
        );

        if (! $units instanceof BillingUnitsData) {
            return null;
        }

        return MediaPricing::amount(
            costThousandths: MediaPricing::costThousandths(units: $units, unitPrice: $unitPrice),
            markupPercent: $videoModel->markupPercent($this->settings->defaultMarkupPercent()),
        );
    }
}
