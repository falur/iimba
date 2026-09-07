<?php

declare(strict_types=1);

use App\Enums\ImageGenerationMode;
use App\Enums\ImageParameter;
use App\Enums\ImagePriceFormula;
use App\Enums\MediaSourceImageField;
use App\Enums\ModelProvider;
use App\Enums\ModelProviderStatus;
use App\Models\ImageModel;

test('модель перечня, включённая и доступная у провайдера, годится для новых запросов', function (): void {
    $imageModel = ImageModel::factory()->create();

    expect($imageModel->isAvailableForNewRequests())->toBeTrue();
});

test('модель не годится для новых запросов, когда она выключена, снята с перечня или недоступна у провайдера', function (ImageModel $imageModel): void {
    expect($imageModel->isAvailableForNewRequests())->toBeFalse();
})->with([
    'выключена администратором' => fn (): ImageModel => ImageModel::factory()->inactive()->create(),
    'убрана из перечня' => fn (): ImageModel => ImageModel::factory()->unlisted()->create(),
    'устарела у провайдера' => fn (): ImageModel => ImageModel::factory()->providerStatus(ModelProviderStatus::Deprecated)->create(),
    'отсутствует у провайдера' => fn (): ImageModel => ImageModel::factory()->providerStatus(ModelProviderStatus::Missing)->create(),
    'не поддерживается приложением' => fn (): ImageModel => ImageModel::factory()->unsupported()->create(),
    'без формулы расчёта' => fn (): ImageModel => ImageModel::factory()->withoutPriceRule()->create(),
    'без цены провайдера' => fn (): ImageModel => ImageModel::factory()->withoutProviderPrice()->create(),
]);

test('параметры модели сохраняются и читаются объектами с допустимыми значениями', function (): void {
    $imageModel = ImageModel::factory()->create()->fresh();

    $parameter = $imageModel->parameter(ImageParameter::ImageSize);

    expect($parameter)->not->toBeNull()
        ->and($parameter->name)->toBe(ImageParameter::ImageSize)
        ->and($parameter->allows('square_hd'))->toBeTrue()
        ->and($parameter->allows('невозможный_размер'))->toBeFalse()
        ->and($imageModel->parameter(ImageParameter::Resolution))->toBeNull();
});

test('режим, единица тарификации и провайдер читаются записью каталога', function (): void {
    $imageModel = ImageModel::factory()->imageEdit()->megapixel()->create()->fresh();

    expect($imageModel->provider)->toBe(ModelProvider::Fal)
        ->and($imageModel->mode)->toBe(ImageGenerationMode::ImageEdit)
        ->and($imageModel->billingUnit())->toBe('megapixels')
        ->and($imageModel->unitPrice())->toBe(300_000)
        ->and($imageModel->requiresImageSize())->toBeTrue()
        ->and($imageModel->source_image_field)->toBe(MediaSourceImageField::Multiple);
});

test('модель без формулы расчёта для новых запросов недоступна', function (): void {
    $imageModel = ImageModel::factory()->withoutPriceRule()->create()->fresh();

    expect($imageModel->price_rule)->toBeNull()
        ->and($imageModel->isAvailableForNewRequests())->toBeFalse();
});

test('модель без цены провайдера для новых запросов недоступна', function (): void {
    $imageModel = ImageModel::factory()->withoutProviderPrice()->create()->fresh();

    expect($imageModel->billingUnit())->toBeNull()
        ->and($imageModel->unitPrice())->toBeNull()
        ->and($imageModel->isAvailableForNewRequests())->toBeFalse();
});

test('модель изменения без поля исходного изображения недоступна', function (): void {
    $imageModel = ImageModel::factory()->imageEdit()->create(['source_image_field' => null])->fresh();

    expect($imageModel->isAvailableForNewRequests())->toBeFalse();
});

test('формула расчёта сохраняется и читается объектом', function (): void {
    $imageModel = ImageModel::factory()->tiered()->create()->fresh();

    expect($imageModel->price_rule?->formula)->toBe(ImagePriceFormula::PerAreaSteps)
        ->and($imageModel->price_rule?->unitsForArea(1024 * 1024))->toBe(1000)
        ->and($imageModel->price_rule?->unitsForArea(2048 * 2048))->toBe(2000)
        ->and($imageModel->unitPrice())->toBe(675_000)
        ->and($imageModel->requiresImageSize())->toBeTrue();
});

test('наценка модели переопределяет наценку по умолчанию', function (): void {
    $withOwnMarkup = ImageModel::factory()->create(['markup_percent' => 30]);
    $withoutOwnMarkup = ImageModel::factory()->create();

    expect($withOwnMarkup->markupPercent(100))->toBe(30)
        ->and($withoutOwnMarkup->markupPercent(100))->toBe(100);
});

test('модель с одним изображением за генерацию не предлагает выбор количества', function (): void {
    $single = ImageModel::factory()->singleImage()->create();
    $multiple = ImageModel::factory()->create();

    expect($single->supportsMultipleImages())->toBeFalse()
        ->and($single->allowsImagesCount(2))->toBeFalse()
        ->and($multiple->supportsMultipleImages())->toBeTrue()
        ->and($multiple->allowsImagesCount(4))->toBeTrue()
        ->and($multiple->allowsImagesCount(5))->toBeFalse()
        ->and($multiple->allowsImagesCount(0))->toBeFalse();
});

test('название и описание для пользователя подставляются из данных провайдера', function (): void {
    $imageModel = ImageModel::factory()->create();

    expect($imageModel->displayName())->toBe($imageModel->provider_name)
        ->and($imageModel->displayDescription())->toBe($imageModel->provider_description);

    $imageModel->name = 'Наше название';
    $imageModel->description = 'Наше описание';

    expect($imageModel->displayName())->toBe('Наше название')
        ->and($imageModel->displayDescription())->toBe('Наше описание');
});
