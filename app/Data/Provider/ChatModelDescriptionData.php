<?php

declare(strict_types=1);

namespace App\Data\Provider;

use Spatie\LaravelData\Attributes\Validation\BooleanType;
use Spatie\LaravelData\Attributes\Validation\IntegerType;
use Spatie\LaravelData\Attributes\Validation\Min;
use Spatie\LaravelData\Attributes\Validation\Nullable;
use Spatie\LaravelData\Attributes\Validation\Present;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\StringType;
use Spatie\LaravelData\Data;

/**
 * Описание одной чат-модели у провайдера. Цены уже приведены к нашей единице —
 * тысячным долям копейки за 1 000 000 токенов, — поэтому слой выше о долларах
 * и о формате провайдера не знает.
 */
final class ChatModelDescriptionData extends Data
{
    public function __construct(
        #[Required, StringType]
        public string $modelCode,
        #[Required, StringType]
        public string $name,
        #[Present, Nullable, StringType]
        public ?string $description,
        #[Required, IntegerType, Min(1)]
        public int $contextLength,
        #[Required, IntegerType, Min(0)]
        public int $inputPricePerMillionTokens,
        #[Required, IntegerType, Min(0)]
        public int $outputPricePerMillionTokens,
        #[Required, BooleanType]
        public bool $isDeprecated,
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
            'contextLength' => 'окно контекста',
            'inputPricePerMillionTokens' => 'цена входящих токенов',
            'outputPricePerMillionTokens' => 'цена исходящих токенов',
            'isDeprecated' => 'признак устаревшей модели',
        ];
    }
}
