<?php

declare(strict_types=1);

namespace App\Data\Provider;

use App\Enums\AudioDurationUnit;
use App\Enums\AudioRangeForm;
use App\Enums\MediaSourceFileField;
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
 * Описание одной аудио-модели у провайдера: имена полей, которыми она
 * принимает текст, исходный файл, слепок голоса, текст песни, голос
 * и длительность, границы длительности в секундах, предел длины текста,
 * перечень голосов и цена за единицу тарификации.
 *
 * Ни вида, ни формулы количества единиц здесь нет: категория провайдера виды
 * не различает, а формулу он публикует только текстом — то и другое приходит
 * из перечня приложения. Поэтому здесь же нет и суждения о том, чего модели
 * не хватает: поле текста есть не у всех — расшифровка принимает только
 * запись, — и решает это синхронизация, знающая вид.
 */
final class AudioModelDescriptionData extends Data
{
    /**
     * @param  string|null  $promptField  имя поля основного текста, если модель его принимает
     * @param  MediaSourceFileField|null  $sourceFileField  поле, которым модель принимает исходный файл
     * @param  string|null  $preparationResultField  поле, которым модель принимает слепок голоса со ступени подготовки
     * @param  AudioRangeForm|null  $rangeForm  чем модель задаёт место работы: достройкой или участком
     * @param  string|null  $rangeStartField  поле первого числа пары
     * @param  string|null  $rangeEndField  поле второго числа пары
     * @param  string|null  $lyricsField  имя поля текста песни, если модель его принимает
     * @param  string|null  $voiceField  путь поля голоса, возможно вложенный через точку
     * @param  string|null  $durationField  имя поля длительности
     * @param  int|null  $durationMin  наименьшая длительность в секундах
     * @param  int|null  $durationMax  наибольшая длительность в секундах
     * @param  int|null  $maxPromptCharacters  предел длины текста, объявленный схемой
     * @param  array<int, AudioVoiceDescriptionData>  $voices  голоса, объявленные схемой модели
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
        #[Required, BooleanType]
        public bool $isDeprecated,
        #[Required, StringType]
        public string $billingUnit,
        #[Required, IntegerType, Min(0)]
        public int $unitPrice,
        #[Present, Nullable, StringType]
        public ?string $promptField = null,
        public ?MediaSourceFileField $sourceFileField = null,
        #[Present, Nullable, StringType]
        public ?string $preparationResultField = null,
        public ?AudioRangeForm $rangeForm = null,
        #[Present, Nullable, StringType]
        public ?string $rangeStartField = null,
        #[Present, Nullable, StringType]
        public ?string $rangeEndField = null,
        #[Present, Nullable, StringType]
        public ?string $lyricsField = null,
        #[Present, Nullable, StringType]
        public ?string $voiceField = null,
        #[Present, Nullable, StringType]
        public ?string $durationField = null,
        public ?AudioDurationUnit $durationUnit = null,
        #[Present, Nullable, IntegerType, Min(1)]
        public ?int $durationMin = null,
        #[Present, Nullable, IntegerType, Min(1)]
        public ?int $durationMax = null,
        #[Present, Nullable, IntegerType, Min(1)]
        public ?int $maxPromptCharacters = null,
        #[ArrayType]
        #[DataCollectionOf(AudioVoiceDescriptionData::class)]
        public array $voices = [],
    ) {}

    /**
     * Предлагает ли модель выбор длительности: поле, его единица и границы
     * приходят из схемы вместе.
     */
    public function offersDuration(): bool
    {
        return $this->durationField !== null
            && $this->durationUnit instanceof AudioDurationUnit
            && $this->durationMin !== null
            && $this->durationMax !== null;
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'modelCode' => 'код модели',
            'name' => 'название модели',
            'description' => 'описание модели',
            'isDeprecated' => 'признак устаревшей модели',
            'billingUnit' => 'единица тарификации',
            'unitPrice' => 'цена за единицу',
            'promptField' => 'поле основного текста',
            'sourceFileField' => 'поле исходного файла',
            'preparationResultField' => 'поле слепка голоса',
            'rangeForm' => 'способ задать место работы',
            'rangeStartField' => 'поле первого числа',
            'rangeEndField' => 'поле второго числа',
            'lyricsField' => 'поле текста песни',
            'voiceField' => 'поле голоса',
            'durationField' => 'поле длительности',
            'durationUnit' => 'единица длительности',
            'durationMin' => 'наименьшая длительность',
            'durationMax' => 'наибольшая длительность',
            'maxPromptCharacters' => 'предел длины текста',
            'voices' => 'голоса модели',
        ];
    }
}
