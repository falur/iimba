<?php

declare(strict_types=1);

use App\Enums\ImageBillingUnit;
use App\Enums\ImageParameter;
use App\Support\ImagePriceRules;
use Illuminate\Support\Facades\Config;

beforeEach(function (): void {
    Config::set('billing.usd_rate_kopecks', 10000);
});

test('правило читается из настройки и переводит цены в тысячные доли копейки', function (): void {
    Config::set('fal.pricing', [
        'fal-ai/flux-2-pro' => [
            'unit' => 'megapixel',
            'first_price' => '0.03',
            'price' => '0.015',
            'counts_input' => true,
        ],
    ]);

    $rule = app(ImagePriceRules::class)->forModel('fal-ai/flux-2-pro');

    expect($rule?->unit)->toBe(ImageBillingUnit::Megapixel)
        ->and($rule?->price)->toBe(150_000)
        ->and($rule?->firstUnitPrice())->toBe(300_000)
        ->and($rule?->countsInput)->toBeTrue()
        ->and($rule?->tiers)->toBeEmpty()
        ->and($rule?->multipliers)->toBeEmpty();
});

test('ступени цены читаются по возрастанию площади', function (): void {
    Config::set('fal.pricing', [
        'bytedance/seedream/v5/pro/text-to-image' => [
            'unit' => 'image',
            'price' => '0.135',
            'tiers' => [
                ['max_pixels' => 4194304, 'price' => '0.135'],
                ['max_pixels' => 2359296, 'price' => '0.0675'],
            ],
        ],
    ]);

    $rule = app(ImagePriceRules::class)->forModel('bytedance/seedream/v5/pro/text-to-image');

    expect($rule?->tiers)->toHaveCount(2)
        ->and($rule?->tiers[0]->maxPixels)->toBe(2359296)
        ->and($rule?->priceForArea(1024 * 1024))->toBe(675_000)
        ->and($rule?->priceForArea(2048 * 2048))->toBe(1_350_000)
        ->and($rule?->priceForArea(4000 * 4000))->toBe(1_350_000);
});

test('множители читаются по параметру генерации', function (): void {
    Config::set('fal.pricing', [
        'fal-ai/nano-banana-2' => [
            'unit' => 'image',
            'price' => '0.08',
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

test('модель без правила и правило без единицы или цены не читаются', function (mixed $rule): void {
    Config::set('fal.pricing', $rule === null ? [] : ['fal-ai/model' => $rule]);

    expect(app(ImagePriceRules::class)->forModel('fal-ai/model'))->toBeNull();
})->with([
    'правила нет' => [null],
    'единица неизвестна' => [['unit' => 'compute_second', 'price' => '0.01']],
    'цена не число' => [['unit' => 'image', 'price' => 'дорого']],
    'цена отрицательна' => [['unit' => 'image', 'price' => '-0.01']],
]);

test('перечень моделей приложения покрыт правилами расчёта', function (): void {
    $rules = app(ImagePriceRules::class);
    $withoutRule = [];

    foreach (config('fal.image_models') as $modelCode) {
        if ($rules->forModel($modelCode) === null) {
            $withoutRule[] = $modelCode;
        }
    }

    expect($withoutRule)->toBeEmpty();
});

test('ценовая таблица задаёт цену сочетанием размера и качества', function (): void {
    $rule = app(ImagePriceRules::class)->forModel('openai/gpt-image-2');

    expect($rule?->matrix)->toHaveCount(18)
        ->and($rule?->priceForValues(['image_size' => '1024x1024', 'quality' => 'high']))->toBe(2_110_000)
        ->and($rule?->priceForValues(['image_size' => '1024x1024', 'quality' => 'low']))->toBe(60_000)
        ->and($rule?->priceForValues(['image_size' => '3840x2160', 'quality' => 'high']))->toBe(4_010_000)
        ->and($rule?->priceForValues(['image_size' => '1024x1024']))->toBeNull()
        ->and($rule?->priceForValues(['image_size' => '640x480', 'quality' => 'high']))->toBeNull();
});

test('правило ограничивает значения параметров теми, цену которых приложение знает', function (): void {
    $rule = app(ImagePriceRules::class)->forModel('openai/gpt-image-2');

    expect($rule?->values['quality'] ?? null)->toBe(['low', 'medium', 'high'])
        ->and($rule?->values['image_size'] ?? null)->toHaveCount(6);
});

test('модель изменения добавляет к цене входное изображение', function (): void {
    $rule = app(ImagePriceRules::class)->forModel('openai/gpt-image-2/edit');

    expect($rule?->inputPrice)->toBe(120_000);
});
