<?php

declare(strict_types=1);

use App\Actions\Video\EstimateVideoGenerationPrice;
use App\Actions\Video\ListAvailableVideoModels;
use App\Data\Billing\BillingUnitsData;
use App\Data\Video\VideoGenerationParameterData;
use App\Data\Video\VideoPriceCombinationData;
use App\Data\Video\VideoPriceMultiplierData;
use App\Data\Video\VideoPriceRuleData;
use App\Enums\VideoGenerationMode;
use App\Enums\VideoParameter;
use App\Enums\VideoPriceFormula;
use App\Models\VideoModel;
use App\Support\MediaPricing;
use App\Support\VideoPricing;

/**
 * Значение параметра генерации видео.
 */
function videoParameterValue(VideoParameter $name, string $value): VideoGenerationParameterData
{
    return new VideoGenerationParameterData(name: $name, value: $value);
}

/**
 * Себестоимость генерации: число единиц по формуле видео, затем общий денежный
 * аппарат.
 *
 * @param  array<int, VideoGenerationParameterData>  $parameters
 */
function videoCostThousandths(
    VideoPriceRuleData $rule,
    int $unitPrice,
    int $durationSeconds,
    array $parameters = [],
): ?int {
    $units = VideoPricing::units(rule: $rule, durationSeconds: $durationSeconds, parameters: $parameters);

    return $units instanceof BillingUnitsData
        ? MediaPricing::costThousandths(units: $units, unitPrice: $unitPrice)
        : null;
}

/**
 * Формула количества единиц с ожидаемой ценой провайдера.
 *
 * @param  array<int, VideoPriceMultiplierData>  $multipliers
 * @param  array<int, VideoPriceCombinationData>  $combinations
 */
function videoPriceRule(
    VideoPriceFormula $formula = VideoPriceFormula::PerSecond,
    int $expectedUnitPrice = 1_000_000,
    array $multipliers = [],
    array $combinations = [],
    int $factor = 1000,
    int $framesPerSecond = 0,
): VideoPriceRuleData {
    return new VideoPriceRuleData(
        formula: $formula,
        expectedUnit: 'seconds',
        expectedUnitPrice: $expectedUnitPrice,
        multipliers: $multipliers,
        combinations: $combinations,
        factor: $factor,
        framesPerSecond: $framesPerSecond,
    );
}

test('единиц столько, сколько секунд в заказанной длительности', function (): void {
    $cost = videoCostThousandths(rule: videoPriceRule(), unitPrice: 1_000_000, durationSeconds: 8);

    expect($cost)->toBe(8_000_000)
        ->and(MediaPricing::providerCost($cost ?? 0))->toBe(8000)
        ->and(MediaPricing::amount(costThousandths: $cost ?? 0, markupPercent: 100))->toBe(16_000);
});

test('у формулы за ролик целиком длительность на цену не влияет', function (): void {
    $rule = videoPriceRule(formula: VideoPriceFormula::PerVideo);

    expect(videoCostThousandths(rule: $rule, unitPrice: 1_000_000, durationSeconds: 5))->toBe(1_000_000)
        ->and(videoCostThousandths(rule: $rule, unitPrice: 1_000_000, durationSeconds: 15))->toBe(1_000_000);
});

test('множитель по значению параметра меняет число единиц', function (string $resolution, int $expectedCost): void {
    $rule = videoPriceRule(multipliers: [
        new VideoPriceMultiplierData(
            parameter: VideoParameter::Resolution,
            values: ['720p' => 1000, '1080p' => 1500, '4k' => 2000],
        ),
    ]);

    $cost = videoCostThousandths(
        rule: $rule,
        unitPrice: 1_000_000,
        durationSeconds: 5,
        parameters: [videoParameterValue(VideoParameter::Resolution, $resolution)],
    );

    expect($cost)->toBe($expectedCost);
})->with([
    ['720p', 5_000_000],
    ['1080p', 7_500_000],
    ['4k', 10_000_000],
]);

test('таблица сочетаний задаёт множитель по паре значений', function (
    string $resolution,
    string $audio,
    int $expectedCost,
): void {
    $rule = videoPriceRule(combinations: [
        new VideoPriceCombinationData(conditions: ['resolution' => '720p', 'generate_audio' => 'false'], factor: 500),
        new VideoPriceCombinationData(conditions: ['resolution' => '4k', 'generate_audio' => 'true'], factor: 1500),
    ]);

    $cost = videoCostThousandths(
        rule: $rule,
        unitPrice: 1_000_000,
        durationSeconds: 4,
        parameters: [
            videoParameterValue(VideoParameter::Resolution, $resolution),
            videoParameterValue(VideoParameter::GenerateAudio, $audio),
        ],
    );

    expect($cost)->toBe($expectedCost);
})->with([
    'без звука вдвое дешевле' => ['720p', 'false', 2_000_000],
    'со звуком по цене провайдера' => ['720p', 'true', 4_000_000],
    'четыре К со звуком в полтора раза дороже' => ['4k', 'true', 6_000_000],
    'сочетания вне таблицы цену не меняют' => ['1080p', 'true', 4_000_000],
]);

test('постоянный множитель правит расхождение цены провайдера с его же тарифом', function (): void {
    $rule = videoPriceRule(factor: 1200);

    expect(videoCostThousandths(rule: $rule, unitPrice: 1_400_000, durationSeconds: 5))->toBe(8_400_000);
});

test('токены выводятся из площади кадра, длительности и частоты кадров', function (): void {
    $rule = videoPriceRule(formula: VideoPriceFormula::PerKilotoken, framesPerSecond: 24);

    // 1280 × 720 × 5 с × 24 кадра / 1024 = 108 000 токенов = 108 тысяч единиц.
    $cost = videoCostThousandths(
        rule: $rule,
        unitPrice: 140_000,
        durationSeconds: 5,
        parameters: [
            videoParameterValue(VideoParameter::Resolution, '720p'),
            videoParameterValue(VideoParameter::AspectRatio, '16:9'),
        ],
    );

    expect($cost)->toBe(108 * 140_000);
});

test('расчёт по токенам без известного размера кадра цену объявить не может', function (): void {
    $rule = videoPriceRule(formula: VideoPriceFormula::PerKilotoken, framesPerSecond: 24);

    $cost = videoCostThousandths(
        rule: $rule,
        unitPrice: 140_000,
        durationSeconds: 5,
        parameters: [videoParameterValue(VideoParameter::Resolution, '720p')],
    );

    expect($cost)->toBeNull();
});

test('нулевая длительность цену объявить не даёт', function (): void {
    expect(videoCostThousandths(rule: videoPriceRule(), unitPrice: 1_000_000, durationSeconds: 0))->toBeNull();
});

test('примерная цена растёт пропорционально длительности', function (): void {
    $videoModel = VideoModel::factory()->create(['markup_percent' => 100]);

    $estimate = app(EstimateVideoGenerationPrice::class);
    $parameters = [videoParameterValue(VideoParameter::Duration, '5')];

    expect($estimate->handle(videoModel: $videoModel, parameters: $parameters, durationSeconds: 5))->toBe(10_000)
        ->and($estimate->handle(videoModel: $videoModel, parameters: $parameters, durationSeconds: 10))->toBe(20_000);
});

test('цена модели без формулы и без цены провайдера неизвестна', function (): void {
    $withoutRule = VideoModel::factory()->withoutPriceRule()->create();
    $withoutPrice = VideoModel::factory()->withoutProviderPrice()->create();

    $estimate = app(EstimateVideoGenerationPrice::class);

    expect($estimate->handle(videoModel: $withoutRule, parameters: [], durationSeconds: 5))->toBeNull()
        ->and($estimate->handle(videoModel: $withoutPrice, parameters: [], durationSeconds: 5))->toBeNull();
});

test('в выбор попадают только доступные модели нужного режима с их параметрами и ценой', function (): void {
    VideoModel::factory()->create(['sort_order' => 1, 'markup_percent' => 100]);
    VideoModel::factory()->inactive()->create(['sort_order' => 2]);
    VideoModel::factory()->unlisted()->create(['sort_order' => 3]);
    VideoModel::factory()->unsupported()->create(['sort_order' => 4]);
    VideoModel::factory()->withoutPriceRule()->create(['sort_order' => 5]);
    VideoModel::factory()->withoutProviderPrice()->create(['sort_order' => 6]);
    VideoModel::factory()->imageToVideo()->create(['sort_order' => 7]);

    $options = app(ListAvailableVideoModels::class)->handle(VideoGenerationMode::TextToVideo);

    expect($options)->toHaveCount(1)
        ->and($options[0]->mode)->toBe(VideoGenerationMode::TextToVideo)
        ->and($options[0]->offersDuration)->toBeTrue()
        ->and($options[0]->estimatedDurationSeconds)->toBe(5)
        ->and($options[0]->estimatedPrice)->toBe(10_000)
        ->and($options[0]->parameters)->toHaveCount(2);
});

test('модель без выбора длительности оценивается за одну секунду', function (): void {
    VideoModel::factory()->videoToVideo()->withoutDuration()->create(['markup_percent' => 100]);

    $options = app(ListAvailableVideoModels::class)->handle(VideoGenerationMode::VideoToVideo);

    expect($options)->toHaveCount(1)
        ->and($options[0]->offersDuration)->toBeFalse()
        ->and($options[0]->estimatedDurationSeconds)->toBe(1)
        ->and($options[0]->estimatedPrice)->toBe(2_000);
});
