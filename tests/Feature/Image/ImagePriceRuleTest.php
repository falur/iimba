<?php

declare(strict_types=1);

use App\Enums\ImageParameter;
use App\Enums\ImagePriceFormula;
use App\Support\ImagePriceRules;
use Illuminate\Support\Facades\Config;

beforeEach(function (): void {
    Config::set('billing.usd_rate_kopecks', 10000);
});

test('формула читается из настройки вместе с ожидаемыми единицей и ценой провайдера', function (): void {
    Config::set('fal.pricing', [
        'fal-ai/flux-2-pro' => [
            'formula' => 'first_plus_extra',
            'expected_unit' => 'processed megapixels',
            'expected_price' => '0.03',
            'extra_unit' => ['numerator' => 1, 'denominator' => 2],
            'counts_input' => true,
        ],
    ]);

    $rule = app(ImagePriceRules::class)->forModel('fal-ai/flux-2-pro');

    expect($rule?->formula)->toBe(ImagePriceFormula::FirstPlusExtra)
        ->and($rule?->expectedUnit)->toBe('processed megapixels')
        ->and($rule?->expectedUnitPrice)->toBe(300_000)
        ->and($rule?->extraUnitNumerator)->toBe(1)
        ->and($rule?->extraUnitDenominator)->toBe(2)
        ->and($rule?->countsInput)->toBeTrue()
        ->and($rule?->roundsAreaUp)->toBeFalse()
        ->and($rule?->steps)->toBeEmpty()
        ->and($rule?->multipliers)->toBeEmpty();
});

test('ступени числа единиц читаются по возрастанию площади', function (): void {
    Config::set('fal.pricing', [
        'bytedance/seedream/v5/pro/text-to-image' => [
            'formula' => 'per_area_steps',
            'expected_unit' => 'units',
            'expected_price' => '0.0675',
            'steps' => [
                ['max_pixels' => 4194304, 'units' => 2000],
                ['max_pixels' => 2359296, 'units' => 1000],
            ],
        ],
    ]);

    $rule = app(ImagePriceRules::class)->forModel('bytedance/seedream/v5/pro/text-to-image');

    expect($rule?->steps)->toHaveCount(2)
        ->and($rule?->steps[0]->maxPixels)->toBe(2359296)
        ->and($rule?->unitsForArea(1024 * 1024))->toBe(1000)
        ->and($rule?->unitsForArea(2048 * 2048))->toBe(2000)
        ->and($rule?->unitsForArea(4000 * 4000))->toBe(2000);
});

test('множители читаются по параметру генерации', function (): void {
    Config::set('fal.pricing', [
        'fal-ai/nano-banana-2' => [
            'formula' => 'per_image',
            'expected_unit' => 'images',
            'expected_price' => '0.08',
            'multipliers' => [
                'resolution' => ['1K' => 1000, '4K' => 2000],
                'неизвестный_параметр' => ['X' => 2000],
            ],
        ],
    ]);

    $rule = app(ImagePriceRules::class)->forModel('fal-ai/nano-banana-2');

    expect($rule?->multipliers)->toHaveCount(1)
        ->and($rule?->multipliers[0]->parameter)->toBe(ImageParameter::Resolution)
        ->and($rule?->multipliers[0]->factorFor('4K'))->toBe(2000)
        ->and($rule?->multipliers[0]->factorFor('2K'))->toBe(1000)
        ->and($rule?->multipliers[0]->factorFor(null))->toBe(1000);
});

test('модель без формулы и формула без единицы или ожидаемой цены не читаются', function (mixed $rule): void {
    Config::set('fal.pricing', $rule === null ? [] : ['fal-ai/model' => $rule]);

    expect(app(ImagePriceRules::class)->forModel('fal-ai/model'))->toBeNull();
})->with([
    'формулы нет' => [null],
    'вид формулы неизвестен' => [['formula' => 'per_compute_second', 'expected_unit' => 'units', 'expected_price' => '0.01']],
    'единица не названа' => [['formula' => 'per_image', 'expected_unit' => '', 'expected_price' => '0.01']],
    'цена не число' => [['formula' => 'per_image', 'expected_unit' => 'images', 'expected_price' => 'дорого']],
    'цена отрицательна' => [['formula' => 'per_image', 'expected_unit' => 'images', 'expected_price' => '-0.01']],
]);

test('перечень моделей приложения покрыт формулами количества единиц', function (): void {
    $rules = app(ImagePriceRules::class);
    $withoutRule = [];

    foreach (config('fal.image_models') as $modelCode) {
        if ($rules->forModel($modelCode) === null) {
            $withoutRule[] = $modelCode;
        }
    }

    expect($withoutRule)->toBeEmpty();
});

test('таблица задаёт число единиц сочетанием размера и качества', function (): void {
    $rule = app(ImagePriceRules::class)->forModel('openai/gpt-image-2');

    expect($rule?->formula)->toBe(ImagePriceFormula::Matrix)
        ->and($rule?->matrix)->toHaveCount(18)
        ->and($rule?->unitsForValues(['image_size' => '1024x1024', 'quality' => 'high']))->toBe(211)
        ->and($rule?->unitsForValues(['image_size' => '1024x1024', 'quality' => 'low']))->toBe(6)
        ->and($rule?->unitsForValues(['image_size' => '3840x2160', 'quality' => 'high']))->toBe(401)
        ->and($rule?->unitsForValues(['image_size' => '1024x1024']))->toBeNull()
        ->and($rule?->unitsForValues(['image_size' => '640x480', 'quality' => 'high']))->toBeNull();
});

test('формула ограничивает значения параметров теми, число единиц которых приложение знает', function (): void {
    $rule = app(ImagePriceRules::class)->forModel('openai/gpt-image-2');

    expect($rule?->values['quality'] ?? null)->toBe(['low', 'medium', 'high'])
        ->and($rule?->values['image_size'] ?? null)->toHaveCount(6);
});

test('модель изменения получает собственную таблицу и надбавку за токены промпта', function (): void {
    $rules = app(ImagePriceRules::class);

    $create = $rules->forModel('openai/gpt-image-2');
    $edit = $rules->forModel('openai/gpt-image-2/edit');

    expect($edit?->unitsForValues(['image_size' => '1024x1024', 'quality' => 'low']))->toBe(15)
        ->and($create?->unitsForValues(['image_size' => '1024x1024', 'quality' => 'low']))->toBe(6)
        ->and($edit?->promptTokenUnitsPerMillion)->toBe(5)
        ->and($create?->promptTokenUnitsPerMillion)->toBe(5)
        ->and($edit?->countsInput)->toBeFalse();
});

test('площадь округляется вверх только у моделей, которым это объявил провайдер', function (): void {
    $rules = app(ImagePriceRules::class);

    expect($rules->forModel('fal-ai/flux-1/schnell')?->roundsAreaUp)->toBeTrue()
        ->and($rules->forModel('fal-ai/flux-2/klein/4b')?->roundsAreaUp)->toBeFalse()
        ->and($rules->forModel('ideogram/v4')?->roundsAreaUp)->toBeFalse();
});

test('вход не тарифицируется там, где провайдер его не считает', function (string $modelCode): void {
    expect(app(ImagePriceRules::class)->forModel($modelCode)?->countsInput)->toBeFalse();
})->with([
    'fal-ai/flux-2/klein/4b/edit',
    'bytedance/seedream/v5/pro/edit',
    'ideogram/v4/image-to-image',
    'openai/gpt-image-2/edit',
    'fal-ai/nano-banana-2/edit',
]);
