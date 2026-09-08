<?php

declare(strict_types=1);

use App\Data\Billing\BillingUnitsData;
use App\Data\Image\ImageGenerationParameterData;
use App\Data\Image\ImagePriceRuleData;
use App\Data\Image\ImageSizeData;
use App\Enums\ImageParameter;
use App\Support\ImagePriceRules;
use App\Support\ImagePricing;
use App\Support\MediaPricing;
use Illuminate\Support\Facades\Config;

/**
 * Расчёт приложения против фактического счёта провайдера. Замеры сняты живыми
 * генерациями 2026-09-06 и 2026-09-07: стоимость запроса у провайдера равна
 * `output_units × unit_price`, и приложение обязано получать ту же величину
 * по своей формуле и цене провайдера за единицу.
 */
beforeEach(function (): void {
    Config::set('billing.usd_rate_kopecks', 10000);
});

/**
 * Стоимость генерации в тысячных долях копейки по формуле каталога и цене
 * провайдера за единицу.
 *
 * @param  array<int, ImageSizeData>  $images
 * @param  array<int, ImageGenerationParameterData>  $parameters
 */
function providerCostThousandths(
    string $modelCode,
    array $images,
    array $parameters = [],
    int $inputPixels = 0,
    string $prompt = '',
): ?int {
    $rule = app(ImagePriceRules::class)->forModel($modelCode);

    if (! $rule instanceof ImagePriceRuleData) {
        return null;
    }

    $units = ImagePricing::units(
        rule: $rule,
        images: $images,
        parameters: $parameters,
        inputPixels: $inputPixels,
        prompt: $prompt,
    );

    return $units instanceof BillingUnitsData
        ? MediaPricing::costThousandths(units: $units, unitPrice: $rule->expectedUnitPrice)
        : null;
}

/**
 * Стоимость запроса у провайдера в тысячных долях копейки: доллары счёта
 * по курсу денежного контура.
 */
function providerBillThousandths(string $costTotalUsd): int
{
    return (int) bcmul(num1: $costTotalUsd, num2: '10000000', scale: 0);
}

test('расчёт совпадает со счётом провайдера на каждом замере', function (
    string $modelCode,
    array $images,
    array $parameters,
    string $costTotalUsd,
): void {
    expect(providerCostThousandths(modelCode: $modelCode, images: $images, parameters: $parameters))
        ->toBe(providerBillThousandths($costTotalUsd));
})->with([
    'flux-1/schnell 1280×1024 — 2 единицы' => [
        'fal-ai/flux-1/schnell',
        [new ImageSizeData(width: 1280, height: 1024)],
        [],
        '0.006',
    ],
    'flux-2/klein/4b 1024×1024 — 1 единица' => [
        'fal-ai/flux-2/klein/4b',
        [new ImageSizeData(width: 1024, height: 1024)],
        [],
        '0.005',
    ],
    'flux-2-pro 1280×1024 — 1,5 единицы' => [
        'fal-ai/flux-2-pro',
        [new ImageSizeData(width: 1280, height: 1024)],
        [],
        '0.045',
    ],
    'qwen-image-3 1024×1024 — 4 единицы' => [
        'alibaba/qwen-image-3/text-to-image',
        [new ImageSizeData(width: 1024, height: 1024)],
        [],
        '0.040',
    ],
    'seedream/v5/pro 2048×2048 — 2 единицы' => [
        'bytedance/seedream/v5/pro/text-to-image',
        [new ImageSizeData(width: 2048, height: 2048)],
        [],
        '0.135',
    ],
    'seedream/v5/pro 1024×1024 — 1 единица' => [
        'bytedance/seedream/v5/pro/text-to-image',
        [new ImageSizeData(width: 1024, height: 1024)],
        [],
        '0.0675',
    ],
    'ideogram/v4 1008×1008 TURBO — 0,72674560546875 единицы' => [
        'ideogram/v4',
        [new ImageSizeData(width: 1008, height: 1008)],
        [new ImageGenerationParameterData(name: ImageParameter::RenderingSpeed, value: 'TURBO')],
        '0.0072675',
    ],
    'gpt-image-2 1024×1024 low — 0,006 единицы по таблице' => [
        'openai/gpt-image-2',
        [new ImageSizeData(width: 1024, height: 1024)],
        [
            new ImageGenerationParameterData(name: ImageParameter::ImageSize, value: '1024x1024'),
            new ImageGenerationParameterData(name: ImageParameter::Quality, value: 'low'),
        ],
        '0.0060',
    ],
]);

test('модель изменения не тарифицирует вход там, где провайдер его не считает', function (): void {
    $withoutInput = providerCostThousandths(
        modelCode: 'fal-ai/flux-2/klein/4b/edit',
        images: [new ImageSizeData(width: 512, height: 512)],
    );

    $withInput = providerCostThousandths(
        modelCode: 'fal-ai/flux-2/klein/4b/edit',
        images: [new ImageSizeData(width: 512, height: 512)],
        inputPixels: 1024 * 768,
    );

    expect($withoutInput)->toBe(providerBillThousandths('0.0025'))
        ->and($withInput)->toBe($withoutInput);
});

test('площади входа и результата округляются вместе, а не порознь', function (): void {
    $cost = providerCostThousandths(
        modelCode: 'fal-ai/flux-2-pro/edit',
        images: [new ImageSizeData(width: 1280, height: 1024)],
        inputPixels: 1024 * 768,
    );

    $asTwoOutputs = providerCostThousandths(
        modelCode: 'fal-ai/flux-2-pro/edit',
        images: [new ImageSizeData(width: 1280, height: 1024), new ImageSizeData(width: 1024, height: 768)],
    );

    expect($cost)->toBe(providerBillThousandths('0.045'))
        ->and($cost)->not->toBe(providerBillThousandths('0.06'))
        ->and($asTwoOutputs)->toBe($cost);
});

test('разрешение 4K удваивает число единиц, а 1K оставляет одно', function (): void {
    $atFourK = providerCostThousandths(
        modelCode: 'fal-ai/nano-banana-pro',
        images: [new ImageSizeData(width: 3840, height: 2160)],
        parameters: [new ImageGenerationParameterData(name: ImageParameter::Resolution, value: '4K')],
    );

    $atOneK = providerCostThousandths(
        modelCode: 'fal-ai/nano-banana-pro',
        images: [new ImageSizeData(width: 1024, height: 1024)],
        parameters: [new ImageGenerationParameterData(name: ImageParameter::Resolution, value: '1K')],
    );

    expect($atFourK)->toBe(providerBillThousandths('0.30'))
        ->and($atOneK)->toBe(providerBillThousandths('0.15'));
});

test('модель изменения с таблицей считается по своей таблице и платы за вход сверх неё не берёт', function (): void {
    $parameters = [
        new ImageGenerationParameterData(name: ImageParameter::ImageSize, value: '1024x1024'),
        new ImageGenerationParameterData(name: ImageParameter::Quality, value: 'low'),
    ];

    $edit = providerCostThousandths(
        modelCode: 'openai/gpt-image-2/edit',
        images: [new ImageSizeData(width: 1024, height: 1024)],
        parameters: $parameters,
        inputPixels: 1024 * 768,
    );

    $create = providerCostThousandths(
        modelCode: 'openai/gpt-image-2',
        images: [new ImageSizeData(width: 1024, height: 1024)],
        parameters: $parameters,
    );

    expect($edit)->toBe(providerBillThousandths('0.015'))
        ->and($create)->toBe(providerBillThousandths('0.006'));
});

test('длинный промпт поднимает цену модели с таблицей и не меняет цену остальных', function (): void {
    $parameters = [
        new ImageGenerationParameterData(name: ImageParameter::ImageSize, value: '1024x1024'),
        new ImageGenerationParameterData(name: ImageParameter::Quality, value: 'low'),
    ];

    $prompt = str_repeat(string: 'к', times: 300);

    $tabulated = providerCostThousandths(
        modelCode: 'openai/gpt-image-2',
        images: [new ImageSizeData(width: 1024, height: 1024)],
        parameters: $parameters,
        prompt: $prompt,
    );

    $perImage = providerCostThousandths(
        modelCode: 'fal-ai/recraft/v4/text-to-image',
        images: [new ImageSizeData(width: 1024, height: 1024)],
        prompt: $prompt,
    );

    expect($tabulated)->toBe(providerBillThousandths('0.0065'))
        ->and($perImage)->toBe(providerBillThousandths('0.04'));
});
