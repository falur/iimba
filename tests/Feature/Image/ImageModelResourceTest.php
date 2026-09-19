<?php

declare(strict_types=1);

use App\Data\Image\ImageSizeLimitsData;
use App\Enums\ImageGenerationMode;
use App\Enums\ModelProviderStatus;
use App\Enums\Permission;
use App\Filament\Resources\ImageModels\ImageModelResource;
use App\Filament\Resources\ImageModels\Pages\EditImageModel;
use App\Filament\Resources\ImageModels\Pages\ListImageModels;
use App\Models\ImageModel;
use App\Models\User;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function (): void {
    applyDeploymentData();

    Config::set('fal.key', 'test-key');
    Config::set('fal.platform_url', 'https://fal.test');
    Config::set('fal.proxy', 'http://proxy.test:4888');
    Config::set('billing.usd_rate_kopecks', 10000);
    Config::set('fal.image_models', ['fal-ai/nano-banana-2']);

    Http::preventStrayRequests();
});

/**
 * Аккаунт, которому разрешён только просмотр каталога изображений.
 */
function imageCatalogViewer(): User
{
    return givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::ImageModelsViewAny,
        Permission::ImageModelsView,
    );
}

test('раздел открывается администратору', function (): void {
    $this->actingAs(administrator())
        ->get(ImageModelResource::getUrl('index'))
        ->assertOk();

    expect(ImageModelResource::canAccess())->toBeTrue();
});

test('раздел закрыт от аккаунта без права просмотра', function (): void {
    $user = givePermissions(User::factory()->withPassword()->create(), Permission::AdminAccess);

    $this->actingAs($user);

    expect(ImageModelResource::canAccess())->toBeFalse();

    $this->get(ImageModelResource::getUrl('index'))->assertForbidden();
});

test('раздел открывается обладателю права его просмотра', function (): void {
    $this->actingAs(imageCatalogViewer())
        ->get(ImageModelResource::getUrl('index'))
        ->assertOk();

    expect(ImageModelResource::canAccess())->toBeTrue();
});

test('создание и удаление моделей недоступны никому', function (): void {
    $administrator = administrator();
    $imageModel = ImageModel::factory()->create();

    $this->actingAs($administrator);

    expect($administrator->can('create', ImageModel::class))->toBeFalse()
        ->and($administrator->can('delete', $imageModel))->toBeFalse()
        ->and(array_keys(ImageModelResource::getPages()))->toBe(['index', 'edit']);
});

test('администратор правит наши поля, а данные провайдера остаются прежними', function (): void {
    $this->actingAs(administrator());

    $imageModel = ImageModel::factory()->create([
        'provider_name' => 'Название провайдера',
        'is_active' => false,
        'sort_order' => 0,
    ]);

    Livewire::test(EditImageModel::class, ['record' => $imageModel->getKey()])
        ->fillForm([
            'is_active' => true,
            'markup_percent' => 150,
            'name' => 'Понятное название',
            'description' => 'Понятное описание',
            'sort_order' => 3,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $imageModel->refresh();

    expect($imageModel->is_active)->toBeTrue()
        ->and($imageModel->markup_percent)->toBe(150)
        ->and($imageModel->name)->toBe('Понятное название')
        ->and($imageModel->description)->toBe('Понятное описание')
        ->and($imageModel->sort_order)->toBe(3)
        ->and($imageModel->provider_name)->toBe('Название провайдера')
        ->and($imageModel->price_rule?->expectedUnitPrice)->toBe(400_000)
        ->and($imageModel->displayName())->toBe('Понятное название');
});

test('администратор переключает активность прямо из таблицы', function (): void {
    $this->actingAs(administrator());

    $imageModel = ImageModel::factory()->inactive()->create();

    Livewire::test(ListImageModels::class)
        ->assertTableColumnExists('is_active')
        ->call('updateTableColumnState', 'is_active', (string) $imageModel->getKey(), true);

    expect($imageModel->refresh()->is_active)->toBeTrue()
        ->and($imageModel->isAvailableForNewRequests())->toBeTrue();
});

test('без права изменения переключатель активности не срабатывает', function (): void {
    $imageModel = ImageModel::factory()->inactive()->create();

    $this->actingAs(imageCatalogViewer());

    Livewire::test(ListImageModels::class)
        ->call('updateTableColumnState', 'is_active', (string) $imageModel->getKey(), true);

    expect($imageModel->refresh()->is_active)->toBeFalse();
});

test('администратор меняет порядок моделей перетаскиванием', function (): void {
    $this->actingAs(administrator());

    $first = ImageModel::factory()->create(['sort_order' => 1]);
    $second = ImageModel::factory()->create(['sort_order' => 2]);

    $page = Livewire::test(ListImageModels::class);

    expect($page->instance()->getTable()->isReorderable())->toBeTrue();

    $page->call('reorderTable', [$second->getKey(), $first->getKey()]);

    expect($second->refresh()->sort_order)->toBe(1)
        ->and($first->refresh()->sort_order)->toBe(2);
});

test('без права изменения порядок моделей перетаскиванием не меняется', function (): void {
    $first = ImageModel::factory()->create(['sort_order' => 1]);
    $second = ImageModel::factory()->create(['sort_order' => 2]);

    $this->actingAs(imageCatalogViewer());

    $page = Livewire::test(ListImageModels::class);

    expect($page->instance()->getTable()->isReorderable())->toBeFalse();

    $page->call('reorderTable', [$second->getKey(), $first->getKey()]);

    expect($first->refresh()->sort_order)->toBe(1)
        ->and($second->refresh()->sort_order)->toBe(2);
});

test('аккаунт с одним правом просмотра список видит, но не меняет и не синхронизирует', function (): void {
    $imageModel = ImageModel::factory()->create();

    $this->actingAs(imageCatalogViewer());

    Livewire::test(ListImageModels::class)
        ->assertTableActionHidden('edit', $imageModel)
        ->assertActionHidden('syncCatalog');
});

test('администратор запускает синхронизацию из раздела', function (): void {
    $this->actingAs(administrator());

    Config::set('fal.pricing', [
        'fal-ai/nano-banana-2' => ['formula' => 'per_image', 'expected_unit' => 'images', 'expected_price' => '0.04'],
    ]);

    Http::fake([
        'fal.test/v1/models/pricing*' => Http::response(['prices' => [[
            'endpoint_id' => 'fal-ai/nano-banana-2',
            'unit' => 'images',
            'unit_price' => '0.04',
        ]], 'has_more' => false, 'next_cursor' => null]),
        'fal.test/v1/models?*' => Http::response(['models' => [[
            'endpoint_id' => 'fal-ai/nano-banana-2',
            'metadata' => [
                'display_name' => 'Nano Banana 2',
                'description' => 'Описание провайдера',
                'category' => 'text-to-image',
                'status' => 'active',
            ],
            'openapi' => ['components' => ['schemas' => ['Input' => ['properties' => [
                'image_size' => ['enum' => ['square_hd']],
                'num_images' => ['type' => 'integer', 'maximum' => 4],
            ]]]]],
        ]], 'has_more' => false, 'next_cursor' => null]),
    ]);

    Livewire::test(ListImageModels::class)
        ->assertActionVisible('syncCatalog')
        ->callAction('syncCatalog');

    $imageModel = ImageModel::query()->where('model_code', 'fal-ai/nano-banana-2')->firstOrFail();

    expect($imageModel->provider_name)->toBe('Nano Banana 2')
        ->and($imageModel->provider_status)->toBe(ModelProviderStatus::Available)
        ->and($imageModel->mode)->toBe(ImageGenerationMode::TextToImage);
});

test('пункт меню каталога изображений скрыт от аккаунта без права на раздел', function (): void {
    $user = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::RolesViewAny,
    );

    $this->actingAs($user)
        ->get('/admin')
        ->assertOk()
        ->assertDontSeeText('Модели изображений');
});

test('каталог показывает компактный набор колонок и действие иконкой', function (): void {
    $this->actingAs(administrator());
    $model = ImageModel::factory()->create();
    $page = Livewire::test(ListImageModels::class)->assertCanSeeTableRecords([$model]);

    expect(array_keys($page->instance()->getTable()->getColumns()))
        ->toBe(['is_active', 'model_code', 'markup_percent', 'provider', 'provider_status', 'synced_at']);
    expect($page->instance()->getTable()->getAction('edit')->isIconButton())->toBeTrue();
});

test('карточка модели показывает служебные данные без возможности их изменить', function (): void {
    $this->actingAs(administrator());
    $model = ImageModel::factory()->create([
        'provider_description' => 'Полное описание провайдера',
        'size_limits' => new ImageSizeLimitsData(maxWidth: 2048),
    ]);

    Livewire::test(EditImageModel::class, ['record' => $model->getKey()])
        ->assertFormFieldIsDisabled('provider')
        ->assertFormFieldIsDisabled('provider_status')
        ->assertFormFieldIsDisabled('is_listed')
        ->assertFormFieldIsDisabled('size_limits')
        ->assertFormFieldIsDisabled('price_rule_details')
        ->assertFormSet([
            'provider_description' => 'Полное описание провайдера',
            'provider_unit_price_raw' => 400000,
        ])
        ->fillForm(['provider_description' => 'Подмена', 'is_listed' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($model->refresh()->provider_description)->toBe('Полное описание провайдера')
        ->and($model->is_listed)->toBeTrue()
        ->and($model->size_limits?->maxWidth)->toBe(2048);
});
