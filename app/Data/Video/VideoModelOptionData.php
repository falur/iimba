<?php

declare(strict_types=1);

namespace App\Data\Video;

use App\Enums\VideoGenerationMode;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

/**
 * Модель в выборе пользователя: название, описание, режим, параметры
 * с допустимыми значениями и примерная цена одной генерации при значениях
 * по умолчанию. Код модели, себестоимость провайдера и размер наценки
 * пользователю не показываются.
 *
 * Длительность модель предлагает не всегда: у части моделей изменения видео
 * результат выходит той же длины, что исходный ролик, и тогда примерная цена
 * объявлена за одну секунду — окончательной она станет после загрузки файла.
 */
final class VideoModelOptionData extends Data
{
    /**
     * @param  array<int, VideoModelParameterData>  $parameters  параметры генерации с допустимыми значениями
     * @param  bool  $offersDuration  предлагает ли модель выбрать длительность
     * @param  int  $estimatedDurationSeconds  длительность, за которую объявлена примерная цена
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?string $description,
        public VideoGenerationMode $mode,
        #[DataCollectionOf(VideoModelParameterData::class)]
        public array $parameters,
        public int $estimatedPrice,
        public bool $offersDuration,
        public int $estimatedDurationSeconds,
    ) {}
}
