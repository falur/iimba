<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Data\Image\ImageGenerationParameterData;
use App\Data\Image\ImageModelOptionData;
use App\Data\Image\ImageModelParameterData;
use App\Enums\ImageGenerationMode;
use App\Enums\ModelProviderStatus;
use App\Models\ImageModel;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Модели выбранного режима, доступные для новой генерации, с их параметрами
 * и примерной ценой при значениях по умолчанию. Выключенные и недоступные
 * модели в выбор не попадают, как и модель, цену которой посчитать нельзя.
 */
final class ListAvailableImageModels
{
    use AsAction;

    public function __construct(private readonly EstimateImageGenerationPrice $estimatePrice) {}

    /**
     * @return array<int, ImageModelOptionData>
     */
    public function handle(ImageGenerationMode $mode): array
    {
        $options = [];

        $imageModels = ImageModel::query()
            ->where(column: 'mode', operator: '=', value: $mode)
            ->where(column: 'is_listed', operator: '=', value: true)
            ->where(column: 'is_active', operator: '=', value: true)
            ->where(column: 'provider_status', operator: '=', value: ModelProviderStatus::Available)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        foreach ($imageModels as $imageModel) {
            $option = $this->option($imageModel);

            if ($option instanceof ImageModelOptionData) {
                $options[] = $option;
            }
        }

        return $options;
    }

    /**
     * Значения параметров по умолчанию: первое допустимое значение каждого.
     * Именно на них считается цена, которую пользователь видит до выбора.
     *
     * @return array<int, ImageGenerationParameterData>
     */
    public function defaultParameters(ImageModel $imageModel): array
    {
        $parameters = [];

        foreach ($imageModel->parameters as $parameter) {
            $value = $parameter->values[0] ?? null;

            if (is_string($value)) {
                $parameters[] = new ImageGenerationParameterData(name: $parameter->name, value: $value);
            }
        }

        return $parameters;
    }

    /**
     * Параметры генерации модели с их допустимыми значениями.
     *
     * @return array<int, ImageModelParameterData>
     */
    private function parametersOf(ImageModel $imageModel): array
    {
        $parameters = [];

        foreach ($imageModel->parameters as $parameter) {
            $parameters[] = $parameter;
        }

        return $parameters;
    }

    /**
     * Модель в выборе пользователя или `null`, если её цену посчитать нельзя.
     */
    private function option(ImageModel $imageModel): ?ImageModelOptionData
    {
        $estimatedPrice = $this->estimatePrice->handle(
            imageModel: $imageModel,
            parameters: $this->defaultParameters($imageModel),
            imagesCount: 1,
        );

        if ($estimatedPrice === null) {
            return null;
        }

        return new ImageModelOptionData(
            id: $imageModel->id,
            name: $imageModel->displayName(),
            description: $imageModel->displayDescription(),
            mode: $imageModel->mode,
            maxImages: $imageModel->max_images,
            parameters: $this->parametersOf($imageModel),
            estimatedPrice: $estimatedPrice,
        );
    }
}
