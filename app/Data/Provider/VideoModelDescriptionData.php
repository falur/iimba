<?php

declare(strict_types=1);

namespace App\Data\Provider;

use App\Data\Video\VideoModelParameterData;
use App\Enums\MediaSourceFileField;
use App\Enums\VideoGenerationMode;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Attributes\Validation\ArrayType;
use Spatie\LaravelData\Attributes\Validation\BooleanType;
use Spatie\LaravelData\Attributes\Validation\IntegerType;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Present;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

/**
 * Описание одной модели видео у провайдера: режим работы, параметры генерации
 * с допустимыми значениями, форма поля исходного файла и цена за единицу
 * тарификации. Формулы количества единиц здесь нет: её провайдер публикует
 * только текстом, и она приходит из настройки приложения.
 */
final class VideoModelDescriptionData extends Data
{
    /**
     * @param  array<int, VideoModelParameterData>  $parameters  параметры генерации с допустимыми значениями
     * @param  string  $billingUnit  название единицы тарификации у провайдера
     * @param  int  $unitPrice  цена провайдера за единицу в тысячных долях копейки
     */
    public function __construct(
        #[Required, StringType]
        public string $modelCode,
        #[Required, StringType]
        public string $name,
        #[Present, Nullable, StringType]
        public ?string $description,
        #[Required]
        public VideoGenerationMode $mode,
        #[Required, ArrayType]
        #[DataCollectionOf(VideoModelParameterData::class)]
        public array $parameters,
        #[Required, BooleanType]
        public bool $isDeprecated,
        #[Required, StringType]
        public string $billingUnit,
        #[Required, IntegerType, Min(0)]
        public int $unitPrice,
        public ?MediaSourceFileField $sourceFileField = null,
    ) {}

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'modelCode' => 'код модели',
            'name' => 'название модели',
            'description' => 'описание модели',
            'mode' => 'режим работы модели',
            'parameters' => 'параметры генерации',
            'isDeprecated' => 'признак устаревшей модели',
            'billingUnit' => 'единица тарификации',
            'unitPrice' => 'цена за единицу',
            'sourceFileField' => 'поле исходного файла',
        ];
    }
}
