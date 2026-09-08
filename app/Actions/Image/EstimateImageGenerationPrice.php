<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Data\Billing\BillingUnitsData;
use App\Data\Image\ImageGenerationParameterData;
use App\Data\Image\ImagePriceRuleData;
use App\Data\Image\ImageSizeData;
use App\Models\ImageModel;
use App\Support\ApplicationSettings;
use App\Support\ImagePricing;
use App\Support\ImageSizeCalculator;
use App\Support\MediaPricing;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Примерная цена одной генерации при выбранных параметрах. Она не хранится,
 * а вычисляется: цену за единицу тарификации даёт провайдер, а количество
 * единиц — формула модели по выбранным параметрам, площади изображений
 * и, у части моделей, по токенам промпта. Модель, размер результата которой
 * из параметров не выводится, цену объявить не может.
 */
final class EstimateImageGenerationPrice
{
    use AsAction;

    /** Размер-заглушка для моделей, у которых цена от площади не зависит. */
    private const int NEUTRAL_SIDE = 1;

    public function __construct(private readonly ApplicationSettings $settings) {}

    /**
     * Цена в копейках или `null`, если посчитать её нельзя.
     *
     * @param  array<int, ImageGenerationParameterData>  $parameters  выбранные значения параметров
     * @param  int  $inputPixels  площадь исходного изображения, если оно есть
     * @param  string  $prompt  промпт: у части моделей его токены входят в счёт
     */
    public function handle(
        ImageModel $imageModel,
        array $parameters,
        int $imagesCount,
        int $inputPixels = 0,
        string $prompt = '',
    ): ?int {
        $rule = $imageModel->price_rule;
        $unitPrice = $imageModel->unitPrice();

        if (! $rule instanceof ImagePriceRuleData || $unitPrice === null) {
            return null;
        }

        $size = $this->imageSize(imageModel: $imageModel, parameters: $parameters);

        if (! $size instanceof ImageSizeData) {
            return null;
        }

        $units = ImagePricing::units(
            rule: $rule,
            images: array_fill(start_index: 0, count: max(1, $imagesCount), value: $size),
            parameters: $parameters,
            inputPixels: $inputPixels,
            prompt: $prompt,
        );

        if (! $units instanceof BillingUnitsData) {
            return null;
        }

        return MediaPricing::amount(
            costThousandths: MediaPricing::costThousandths(units: $units, unitPrice: $unitPrice),
            markupPercent: $imageModel->markupPercent($this->settings->defaultMarkupPercent()),
        );
    }

    /**
     * Размер одного изображения результата, вписанный в ограничения модели.
     * Там, где цена от площади не зависит, размер не нужен.
     *
     * @param  array<int, ImageGenerationParameterData>  $parameters
     */
    private function imageSize(ImageModel $imageModel, array $parameters): ?ImageSizeData
    {
        if (! $imageModel->requiresImageSize()) {
            return new ImageSizeData(width: self::NEUTRAL_SIDE, height: self::NEUTRAL_SIDE);
        }

        return ImageSizeCalculator::resolve(parameters: $parameters, limits: $imageModel->size_limits);
    }
}
