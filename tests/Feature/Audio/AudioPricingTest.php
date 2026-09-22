<?php

declare(strict_types=1);

use App\Actions\Audio\EstimateAudioGenerationPrice;
use App\Actions\Audio\ResolveAudioDuration;
use App\Data\Audio\AudioPriceRuleData;
use App\Data\Billing\BillingUnitsData;
use App\Enums\AudioPriceFormula;
use App\Models\AudioModel;
use App\Support\AudioPriceRuleSummary;
use App\Support\AudioPricing;
use App\Support\MediaPricing;
use Illuminate\Http\UploadedFile;

/**
 * Формула количества единиц с ожидаемой ценой провайдера.
 */
function audioPriceRule(
    AudioPriceFormula $formula = AudioPriceFormula::PerKilocharacter,
    string $expectedUnit = '1000 characters',
    int $expectedUnitPrice = 1_000_000,
): AudioPriceRuleData {
    return new AudioPriceRuleData(
        formula: $formula,
        expectedUnit: $expectedUnit,
        expectedUnitPrice: $expectedUnitPrice,
    );
}

/**
 * Запись заданной длительности во временном файле. Её разбирает тот же
 * `ffprobe`, которым приложение читает длительность загруженной записи,
 * поэтому подделать её содержимым нельзя.
 */
function audioFileOfSeconds(int $seconds): string
{
    $path = sys_get_temp_dir().'/audio-duration-'.uniqid().'.mp3';

    exec(command: sprintf(
        'ffmpeg -hide_banner -loglevel error -f lavfi -i anullsrc=r=44100:cl=mono -t %d -y %s 2>&1',
        $seconds,
        escapeshellarg($path),
    ), result_code: $exitCode);

    expect($exitCode)->toBe(0);

    return $path;
}

/**
 * Себестоимость генерации: число единиц по формуле аудио, затем общий
 * денежный аппарат.
 */
function audioCostThousandths(
    AudioPriceRuleData $rule,
    int $unitPrice,
    int $promptCharacters = 0,
    ?int $durationSeconds = null,
): ?int {
    $units = AudioPricing::units(
        rule: $rule,
        promptCharacters: $promptCharacters,
        durationSeconds: $durationSeconds,
    );

    return $units instanceof BillingUnitsData
        ? MediaPricing::costThousandths(units: $units, unitPrice: $unitPrice)
        : null;
}

test('за тысячу знаков единиц столько, сколько тысяч знаков в тексте', function (int $characters, int $numerator, int $denominator): void {
    $units = AudioPricing::units(
        rule: audioPriceRule(),
        promptCharacters: $characters,
        durationSeconds: null,
    );

    expect($units?->numerator)->toBe($numerator)
        ->and($units?->denominator)->toBe($denominator);
})->with([
    'ровно тысяча' => [1000, 1, 1],
    'половина' => [500, 1, 2],
    'полторы тысячи' => [1500, 3, 2],
    'один знак' => [1, 1, 1000],
    'дробное число тысяч' => [1234, 617, 500],
]);

test('за секунду единиц столько, сколько секунд заказано', function (): void {
    $units = AudioPricing::units(rule: audioPriceRule(AudioPriceFormula::PerSecond), promptCharacters: 0, durationSeconds: 22);

    expect($units?->numerator)->toBe(22)
        ->and($units?->denominator)->toBe(1);
});

test('за минуту единиц столько, сколько минут в заказанной длительности', function (int $seconds, int $numerator, int $denominator): void {
    $units = AudioPricing::units(
        rule: audioPriceRule(AudioPriceFormula::PerMinute),
        promptCharacters: 0,
        durationSeconds: $seconds,
    );

    expect($units?->numerator)->toBe($numerator)
        ->and($units?->denominator)->toBe($denominator);
})->with([
    'ровно минута' => [60, 1, 1],
    'полминуты' => [30, 1, 2],
    'десять минут' => [600, 10, 1],
    'дробная минута' => [90, 3, 2],
    'одна секунда' => [1, 1, 60],
]);

test('за генерацию единица одна, и ни текст, ни длительность её не меняют', function (): void {
    $rule = audioPriceRule(AudioPriceFormula::PerGeneration);

    $short = AudioPricing::units(rule: $rule, promptCharacters: 10, durationSeconds: 5);
    $long = AudioPricing::units(rule: $rule, promptCharacters: 100_000, durationSeconds: 600);

    expect($short?->numerator)->toBe(1)
        ->and($short?->denominator)->toBe(1)
        ->and($long)->toEqual($short);
});

test('формула без своих данных числа единиц не даёт', function (AudioPriceFormula $formula, int $characters, ?int $duration): void {
    expect(AudioPricing::units(rule: audioPriceRule($formula), promptCharacters: $characters, durationSeconds: $duration))
        ->toBeNull();
})->with([
    'за тысячу знаков без текста' => [AudioPriceFormula::PerKilocharacter, 0, 60],
    'за секунду без длительности' => [AudioPriceFormula::PerSecond, 100, null],
    'за секунду с нулевой длительностью' => [AudioPriceFormula::PerSecond, 100, 0],
    'за минуту без длительности' => [AudioPriceFormula::PerMinute, 100, null],
]);

test('себестоимость округляется вверх до тысячной доли копейки', function (): void {
    // Тысяча знаков по 0,001 ₽ за тысячу: 100 тысячных долей копейки.
    expect(audioCostThousandths(rule: audioPriceRule(), unitPrice: 100, promptCharacters: 1000))->toBe(100)
        // Один знак той же цены — дробная доля, и она округляется вверх до целой.
        ->and(audioCostThousandths(rule: audioPriceRule(), unitPrice: 100, promptCharacters: 1))->toBe(1);
});

test('дробная длительность считается точно, а не по округлённым минутам', function (): void {
    $rule = audioPriceRule(formula: AudioPriceFormula::PerMinute, expectedUnit: 'minutes');

    // 90 секунд по цене 6 000 000 за минуту — полторы минуты, а не две.
    expect(audioCostThousandths(rule: $rule, unitPrice: 6_000_000, durationSeconds: 90))->toBe(9_000_000);
});

test('цена генерации считается по цене провайдера и наценке модели', function (): void {
    $model = AudioModel::factory()->create([
        'provider_unit_price' => 1_000_000,
        'markup_percent' => 100,
    ]);

    // Тысяча знаков по 10 ₽ за тысячу и наценка 100% дают 20 ₽.
    expect(app(EstimateAudioGenerationPrice::class)->handle(
        audioModel: $model,
        promptCharacters: 1000,
        durationSeconds: null,
    ))->toBe(20_00);
});

test('своя наценка модели важнее наценки по умолчанию', function (): void {
    $withoutOwn = AudioModel::factory()->create(['provider_unit_price' => 1_000_000, 'markup_percent' => null]);
    $withOwn = AudioModel::factory()->create(['provider_unit_price' => 1_000_000, 'markup_percent' => 50]);

    $estimate = app(EstimateAudioGenerationPrice::class);

    expect($estimate->handle(audioModel: $withoutOwn, promptCharacters: 1000, durationSeconds: null))->toBe(20_00)
        ->and($estimate->handle(audioModel: $withOwn, promptCharacters: 1000, durationSeconds: null))->toBe(15_00);
});

test('цена растёт вместе с длиной текста и с длительностью', function (): void {
    $estimate = app(EstimateAudioGenerationPrice::class);
    $speech = AudioModel::factory()->create(['provider_unit_price' => 1_000_000]);
    $music = AudioModel::factory()->music()->create(['provider_unit_price' => 20_000]);

    $short = $estimate->handle(audioModel: $speech, promptCharacters: 500, durationSeconds: null);
    $long = $estimate->handle(audioModel: $speech, promptCharacters: 2000, durationSeconds: null);
    $brief = $estimate->handle(audioModel: $music, promptCharacters: 10, durationSeconds: 30);
    $lengthy = $estimate->handle(audioModel: $music, promptCharacters: 10, durationSeconds: 300);

    expect($long)->toBeGreaterThan($short)
        ->and($lengthy)->toBeGreaterThan($brief);
});

test('цена считается на границах длительности и длины текста', function (): void {
    $estimate = app(EstimateAudioGenerationPrice::class);
    $effect = AudioModel::factory()->soundEffect()->create(['provider_unit_price' => 20_000]);
    $speech = AudioModel::factory()->create(['provider_unit_price' => 1_000_000, 'max_prompt_characters' => 5000]);

    expect($estimate->handle(audioModel: $effect, promptCharacters: 5, durationSeconds: (int) $effect->duration_min))
        ->toBeGreaterThan(0)
        ->and($estimate->handle(audioModel: $effect, promptCharacters: 5, durationSeconds: (int) $effect->duration_max))
        ->toBeGreaterThan(0)
        // Один знак по 10 ₽ за тысячу — копейка себестоимости, и с наценкой 100% это 2 копейки.
        ->and($estimate->handle(audioModel: $speech, promptCharacters: 1, durationSeconds: null))->toBe(2)
        ->and($estimate->handle(audioModel: $speech, promptCharacters: 5000, durationSeconds: null))->toBe(100_00);
});

test('модель без формулы или без цены провайдера цену не объявляет', function (string $state): void {
    $model = AudioModel::factory()->{$state}()->create();

    expect(app(EstimateAudioGenerationPrice::class)->handle(
        audioModel: $model,
        promptCharacters: 1000,
        durationSeconds: 60,
    ))->toBeNull();
})->with([
    'без формулы' => ['withoutPriceRule'],
    'без цены провайдера' => ['withoutProviderPrice'],
]);

test('модель, которой формула считает по длительности, без длительности цену не объявляет', function (): void {
    $model = AudioModel::factory()->music()->create();

    expect(app(EstimateAudioGenerationPrice::class)->handle(
        audioModel: $model,
        promptCharacters: 1000,
        durationSeconds: null,
    ))->toBeNull();
});

test('панель видит формулу словами вместе с границами и пределом текста', function (): void {
    $summary = AudioPriceRuleSummary::of(AudioModel::factory()->soundEffect()->create([
        'max_prompt_characters' => 450,
    ]));

    expect($summary)->toContain('за секунду звучания')
        ->and($summary)->toContain('длительность: от 1 до 22 с, полем duration_seconds')
        ->and($summary)->toContain('предел длины текста: 450 знаков')
        ->and($summary)->toContain('ожидаемая цена провайдера');
});

test('панель видит расхождение пришедшей цены с объявленной формулой', function (): void {
    $model = AudioModel::factory()->create([
        'provider_unit_price' => 2_000_000,
        'provider_billing_unit' => 'characters',
    ]);

    expect(AudioPriceRuleSummary::of($model))->toContain('расхождение: провайдер отдаёт')
        ->and($model->isAvailableForNewRequests())->toBeTrue();
});

test('панель сообщает о модели без формулы, а не считает её цену', function (): void {
    expect(AudioPriceRuleSummary::of(AudioModel::factory()->withoutPriceRule()->create()))
        ->toContain('формула расчёта не задана');
});

test('у расшифровки единицы считаются по длительности загруженной записи', function (): void {
    $model = AudioModel::factory()->transcription()->create([
        'provider_unit_price' => 6_000_000,
        'markup_percent' => 100,
    ]);

    // 90 секунд записи — полторы минуты, а не две: 60 ₽ за минуту и наценка 100%.
    expect(app(EstimateAudioGenerationPrice::class)->handle(
        audioModel: $model,
        promptCharacters: 0,
        durationSeconds: 90,
    ))->toBe(180_00);
});

test('расшифровка берёт длительность из самой записи, а не из заказанной величины', function (): void {
    $transcription = AudioModel::factory()->transcription()->create();
    $music = AudioModel::factory()->music()->create();
    $resolve = app(ResolveAudioDuration::class);

    $record = audioFileOfSeconds(3);

    try {
        expect($resolve->handle(
            audioModel: $transcription,
            durationSeconds: 600,
            sourceFile: new UploadedFile(path: $record, originalName: 'запись.mp3', test: true),
        ))->toBe(3)
            ->and($resolve->handle(audioModel: $music, durationSeconds: 30))->toBe(30);
    } finally {
        @unlink($record);
    }
});

test('расшифровка без записи и с нечитаемой записью длительности не даёт', function (): void {
    $model = AudioModel::factory()->transcription()->create();
    $resolve = app(ResolveAudioDuration::class);

    $broken = tempnam(sys_get_temp_dir(), 'битая-запись').'.mp3';
    file_put_contents($broken, 'это не аудио');

    try {
        expect($resolve->handle(audioModel: $model, durationSeconds: 600))->toBeNull()
            ->and($resolve->handle(
                audioModel: $model,
                sourceFile: new UploadedFile(path: $broken, originalName: 'запись.mp3', test: true),
            ))->toBeNull();
    } finally {
        @unlink($broken);
    }
});

test('модель, длительность которой взять неоткуда, цены не объявляет', function (): void {
    $model = AudioModel::factory()->music()->create();

    expect(app(EstimateAudioGenerationPrice::class)->handle(
        audioModel: $model,
        promptCharacters: 100,
        durationSeconds: null,
    ))->toBeNull();
});

test('цена двухступенчатой модели складывается из подготовки и озвучки', function (): void {
    $model = AudioModel::factory()->twoStage()->create([
        'markup_percent' => 0,
        'provider_unit_price' => 1_000_000,
        'preparation_provider_unit_price' => 60_000,
    ]);

    // Тысяча знаков по 1 000 000 за тысячу — 1 000 000 долей копейки,
    // минута образца по 60 000 за минуту — ещё 60 000.
    $cost = AudioPricing::costThousandths(
        rule: $model->price_rule,
        unitPrice: 1_000_000,
        preparationRule: $model->preparation_price_rule,
        preparationUnitPrice: 60_000,
        promptCharacters: 1000,
        durationSeconds: 60,
    );

    expect($cost)->toBe(1_060_000)
        ->and(app(EstimateAudioGenerationPrice::class)->handle(
            audioModel: $model,
            promptCharacters: 1000,
            durationSeconds: 60,
        ))->toBe(MediaPricing::amount(costThousandths: 1_060_000, markupPercent: 0));
});

test('длительность образца меняет только ступень подготовки', function (): void {
    $model = AudioModel::factory()->twoStage()->create([
        'markup_percent' => 0,
        'provider_unit_price' => 1_000_000,
        'preparation_provider_unit_price' => 60_000,
    ]);

    $estimate = app(EstimateAudioGenerationPrice::class);

    $shortSample = $estimate->handle(audioModel: $model, promptCharacters: 1000, durationSeconds: 30);
    $longSample = $estimate->handle(audioModel: $model, promptCharacters: 1000, durationSeconds: 120);

    expect($shortSample)->toBe(MediaPricing::amount(costThousandths: 1_030_000, markupPercent: 0))
        ->and($longSample)->toBe(MediaPricing::amount(costThousandths: 1_120_000, markupPercent: 0));
});

test('двухступенчатая модель без длительности образца цены не объявляет', function (): void {
    $model = AudioModel::factory()->twoStage()->create();

    expect(app(EstimateAudioGenerationPrice::class)->handle(
        audioModel: $model,
        promptCharacters: 1000,
        durationSeconds: null,
    ))->toBeNull();
});

test('двухступенчатая модель без цены подготовки цены не объявляет', function (): void {
    $model = AudioModel::factory()->twoStage()->create(['preparation_provider_unit_price' => null]);

    expect(app(EstimateAudioGenerationPrice::class)->handle(
        audioModel: $model,
        promptCharacters: 1000,
        durationSeconds: 60,
    ))->toBeNull();
});

test('цена видов с исходным файлом считается по его длительности', function (string $state, int $seconds, int $costThousandths): void {
    $model = AudioModel::factory()->{$state}()->create([
        'markup_percent' => 0,
        'provider_unit_price' => 20_000,
    ]);

    expect(app(EstimateAudioGenerationPrice::class)->handle(
        audioModel: $model,
        promptCharacters: 0,
        durationSeconds: $seconds,
    ))->toBe(MediaPricing::amount(costThousandths: $costThousandths, markupPercent: 0));
})->with([
    'изменение аудио' => ['audioEdit', 30, 600_000],
    'звук к видео' => ['videoSound', 8, 160_000],
]);

test('цена вида с исходным файлом без длительности не объявляется', function (string $state): void {
    $model = AudioModel::factory()->{$state}()->create();

    expect(app(EstimateAudioGenerationPrice::class)->handle(
        audioModel: $model,
        promptCharacters: 100,
        durationSeconds: null,
    ))->toBeNull();
})->with([
    'изменение аудио' => ['audioEdit'],
    'звук к видео' => ['videoSound'],
]);
