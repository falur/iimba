<?php

declare(strict_types=1);

namespace App\Actions\Video;

use App\Data\Video\VideoGenerationParameterData;
use App\Data\Video\VideoModelOptionData;
use App\Data\Video\VideoModelParameterData;
use App\Enums\ModelProviderStatus;
use App\Enums\VideoGenerationMode;
use App\Enums\VideoParameter;
use App\Models\VideoModel;
use App\Support\VideoDuration;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Модели выбранного режима, доступные для новой генерации, с их параметрами
 * и примерной ценой при значениях по умолчанию. Выключенные и недоступные
 * модели в выбор не попадают, как и модель, цену которой посчитать нельзя.
 */
final class ListAvailableVideoModels
{
    use AsAction;

    /**
     * Длительность, за которую объявляется цена модели, длительности
     * не предлагающей: она станет известна вместе с исходным роликом,
     * а до того цена объявляется за секунду.
     */
    private const int NEUTRAL_DURATION_SECONDS = 1;

    public function __construct(private readonly EstimateVideoGenerationPrice $estimatePrice) {}

    /**
     * @return array<int, VideoModelOptionData>
     */
    public function handle(VideoGenerationMode $mode): array
    {
        $options = [];

        $videoModels = VideoModel::query()
            ->where(column: 'mode', operator: '=', value: $mode)
            ->where(column: 'is_listed', operator: '=', value: true)
            ->where(column: 'is_active', operator: '=', value: true)
            ->where(column: 'provider_status', operator: '=', value: ModelProviderStatus::Available)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        foreach ($videoModels as $videoModel) {
            $option = $this->option($videoModel);

            if ($option instanceof VideoModelOptionData) {
                $options[] = $option;
            }
        }

        return $options;
    }

    /**
     * Значения параметров по умолчанию: первое допустимое значение каждого.
     * Именно на них считается цена, которую пользователь видит до выбора.
     *
     * @return array<int, VideoGenerationParameterData>
     */
    public function defaultParameters(VideoModel $videoModel): array
    {
        $parameters = [];

        foreach ($videoModel->parameters as $parameter) {
            $value = $parameter->values[0] ?? null;

            if (is_string($value)) {
                $parameters[] = new VideoGenerationParameterData(name: $parameter->name, value: $value);
            }
        }

        return $parameters;
    }

    /**
     * Длительность по умолчанию: первое предложенное значение. Модель, её
     * не предлагающая, оценивается за секунду.
     */
    public function defaultDurationSeconds(VideoModel $videoModel): int
    {
        $duration = $videoModel->parameter(VideoParameter::Duration);
        $value = $duration?->values[0] ?? null;

        return $value === null
            ? self::NEUTRAL_DURATION_SECONDS
            : VideoDuration::secondsOf($value) ?? self::NEUTRAL_DURATION_SECONDS;
    }

    /**
     * Параметры генерации модели с их допустимыми значениями.
     *
     * @return array<int, VideoModelParameterData>
     */
    private function parametersOf(VideoModel $videoModel): array
    {
        $parameters = [];

        foreach ($videoModel->parameters as $parameter) {
            $parameters[] = $parameter;
        }

        return $parameters;
    }

    /**
     * Модель в выборе пользователя или `null`, если её цену посчитать нельзя.
     */
    private function option(VideoModel $videoModel): ?VideoModelOptionData
    {
        $durationSeconds = $this->defaultDurationSeconds($videoModel);

        $estimatedPrice = $this->estimatePrice->handle(
            videoModel: $videoModel,
            parameters: $this->defaultParameters($videoModel),
            durationSeconds: $durationSeconds,
        );

        if ($estimatedPrice === null) {
            return null;
        }

        return new VideoModelOptionData(
            id: $videoModel->id,
            name: $videoModel->displayName(),
            description: $videoModel->displayDescription(),
            mode: $videoModel->mode,
            parameters: $this->parametersOf($videoModel),
            estimatedPrice: $estimatedPrice,
            offersDuration: $videoModel->parameter(VideoParameter::Duration) !== null,
            estimatedDurationSeconds: $durationSeconds,
        );
    }
}
