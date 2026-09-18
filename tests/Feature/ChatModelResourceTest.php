<?php

declare(strict_types=1);

use App\Enums\ModelProviderStatus;
use App\Enums\Permission;
use App\Filament\Resources\ChatModels\ChatModelResource;
use App\Filament\Resources\ChatModels\Pages\EditChatModel;
use App\Filament\Resources\ChatModels\Pages\ListChatModels;
use App\Models\ChatModel;
use App\Models\Setting;
use App\Models\User;
use App\Support\ApplicationSettings;
use Filament\Actions\Action;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function (): void {
    applyDeploymentData();

    Config::set('openrouter.base_url', 'https://provider.test/api/v1');
    Config::set('openrouter.proxy', 'http://proxy.test:4888');
    Config::set('openrouter.chat_models', ['anthropic/claude-opus-5']);

    Http::preventStrayRequests();
});

test('раздел открывается администратору', function (): void {
    $this->actingAs(administrator())
        ->get(ChatModelResource::getUrl('index'))
        ->assertOk();

    expect(ChatModelResource::canAccess())->toBeTrue();
});

test('раздел закрыт от аккаунта без права просмотра', function (): void {
    $user = givePermissions(User::factory()->withPassword()->create(), Permission::AdminAccess);

    $this->actingAs($user);

    expect(ChatModelResource::canAccess())->toBeFalse();

    $this->get(ChatModelResource::getUrl('index'))->assertForbidden();
});

test('создание и удаление моделей недоступны никому', function (): void {
    $administrator = administrator();
    $chatModel = ChatModel::factory()->create();

    $this->actingAs($administrator);

    expect($administrator->can('create', ChatModel::class))->toBeFalse()
        ->and($administrator->can('delete', $chatModel))->toBeFalse()
        ->and(array_keys(ChatModelResource::getPages()))->toBe(['index', 'edit']);
});

test('администратор правит наши поля, а данные провайдера остаются прежними', function (): void {
    $this->actingAs(administrator());

    $chatModel = ChatModel::factory()->create([
        'provider_name' => 'Название провайдера',
        'is_active' => false,
        'sort_order' => 0,
    ]);

    Livewire::test(EditChatModel::class, ['record' => $chatModel->getKey()])
        ->fillForm([
            'is_active' => true,
            'markup_percent' => 150,
            'name' => 'Понятное название',
            'description' => 'Понятное описание',
            'sort_order' => 3,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $chatModel->refresh();

    expect($chatModel->is_active)->toBeTrue()
        ->and($chatModel->markup_percent)->toBe(150)
        ->and($chatModel->name)->toBe('Понятное название')
        ->and($chatModel->description)->toBe('Понятное описание')
        ->and($chatModel->sort_order)->toBe(3)
        ->and($chatModel->provider_name)->toBe('Название провайдера')
        ->and($chatModel->displayName())->toBe('Понятное название');
});

test('администратор переключает активность прямо из таблицы', function (): void {
    $this->actingAs(administrator());

    $chatModel = ChatModel::factory()->inactive()->create();

    Livewire::test(ListChatModels::class)
        ->assertTableColumnExists('is_active')
        ->call('updateTableColumnState', 'is_active', (string) $chatModel->getKey(), true);

    expect($chatModel->refresh()->is_active)->toBeTrue()
        ->and($chatModel->isAvailableForNewRequests())->toBeTrue();

    Livewire::test(ListChatModels::class)
        ->call('updateTableColumnState', 'is_active', (string) $chatModel->getKey(), false);

    expect($chatModel->refresh()->is_active)->toBeFalse();
});

test('без права изменения переключатель активности не срабатывает', function (): void {
    $user = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::ChatModelsViewAny,
        Permission::ChatModelsView,
    );
    $chatModel = ChatModel::factory()->inactive()->create();

    $this->actingAs($user);

    Livewire::test(ListChatModels::class)
        ->call('updateTableColumnState', 'is_active', (string) $chatModel->getKey(), true);

    expect($chatModel->refresh()->is_active)->toBeFalse();
});

test('администратор меняет порядок моделей перетаскиванием', function (): void {
    $this->actingAs(administrator());

    $first = ChatModel::factory()->create(['sort_order' => 1]);
    $second = ChatModel::factory()->create(['sort_order' => 2]);

    $page = Livewire::test(ListChatModels::class);

    expect($page->instance()->getTable()->isReorderable())->toBeTrue();

    $page->call('reorderTable', [$second->getKey(), $first->getKey()]);

    expect($second->refresh()->sort_order)->toBe(1)
        ->and($first->refresh()->sort_order)->toBe(2);
});

test('без права изменения порядок моделей перетаскиванием не меняется', function (): void {
    $user = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::ChatModelsViewAny,
        Permission::ChatModelsView,
    );
    $first = ChatModel::factory()->create(['sort_order' => 1]);
    $second = ChatModel::factory()->create(['sort_order' => 2]);

    $this->actingAs($user);

    $page = Livewire::test(ListChatModels::class);

    expect($page->instance()->getTable()->isReorderable())->toBeFalse();

    $page->call('reorderTable', [$second->getKey(), $first->getKey()]);

    expect($first->refresh()->sort_order)->toBe(1)
        ->and($second->refresh()->sort_order)->toBe(2);
});

test('аккаунт с одним правом просмотра список видит, но не меняет и не синхронизирует', function (): void {
    $user = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::ChatModelsViewAny,
        Permission::ChatModelsView,
    );
    $chatModel = ChatModel::factory()->create();

    $this->actingAs($user)->get(ChatModelResource::getUrl('index'))->assertOk();

    Livewire::test(ListChatModels::class)
        ->assertTableActionHidden('edit', $chatModel)
        ->assertActionHidden('syncCatalog')
        ->assertActionHidden('defaultMarkup');
});

test('администратор запускает синхронизацию из раздела', function (): void {
    $this->actingAs(administrator());

    Http::fake([
        'provider.test/api/v1/models' => Http::response(['data' => [[
            'id' => 'anthropic/claude-opus-5',
            'name' => 'Claude Opus 5',
            'description' => 'Описание',
            'context_length' => 200000,
            'architecture' => ['output_modalities' => ['text']],
            'pricing' => ['prompt' => '0.000015', 'completion' => '0.000075'],
        ]]]),
    ]);

    Livewire::test(ListChatModels::class)
        ->assertActionVisible('syncCatalog')
        ->callAction('syncCatalog');

    $chatModel = ChatModel::query()->where('model_code', 'anthropic/claude-opus-5')->firstOrFail();

    expect($chatModel->provider_name)->toBe('Claude Opus 5')
        ->and($chatModel->provider_status)->toBe(ModelProviderStatus::Available);
});

test('администратор меняет наценку по умолчанию из раздела', function (): void {
    $this->actingAs(administrator());

    Livewire::test(ListChatModels::class)
        ->mountAction('defaultMarkup')
        ->assertSchemaStateSet(['default_markup_percent' => 100])
        ->setActionData(['default_markup_percent' => 140])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect(app(ApplicationSettings::class)->defaultMarkupPercent())->toBe(140)
        ->and(Setting::query()->where('key', Setting::DEFAULT_MARKUP_PERCENT)->value('value'))->toBe('140');
});

test('отрицательная наценка по умолчанию не сохраняется', function (): void {
    $this->actingAs(administrator());

    Livewire::test(ListChatModels::class)
        ->mountAction('defaultMarkup')
        ->setActionData(['default_markup_percent' => -10])
        ->callMountedAction()
        ->assertHasActionErrors(['default_markup_percent']);

    expect(app(ApplicationSettings::class)->defaultMarkupPercent())->toBe(100);
});

test('пункт меню каталога скрыт от аккаунта без права на раздел', function (): void {
    $user = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::RolesViewAny,
    );

    $this->actingAs($user)
        ->get('/admin')
        ->assertOk()
        ->assertDontSeeText('Чат-модели');
});

test('таблица содержит только выбранные колонки и иконку изменения', function (): void {
    $this->actingAs(administrator());
    $chatModel = ChatModel::factory()->create();

    $page = Livewire::test(ListChatModels::class)
        ->assertCanSeeTableRecords([$chatModel])
        ->assertTableActionExists('edit', fn (Action $action): bool => $action->isIconButton(), $chatModel);

    expect(array_keys($page->instance()->getTable()->getColumns()))->toBe([
        'is_active', 'model_code', 'markup_percent', 'provider', 'provider_status', 'synced_at',
    ]);
});

test('форма показывает все поля модели и защищает данные каталога от изменения', function (): void {
    $this->actingAs(administrator());
    $chatModel = ChatModel::factory()->create([
        'provider_description' => 'Полное описание модели у провайдера',
        'description' => 'Наше описание модели',
    ]);

    $page = Livewire::test(EditChatModel::class, ['record' => $chatModel->getKey()])
        ->assertFormSet([
            'provider_description' => 'Полное описание модели у провайдера',
            'description' => 'Наше описание модели',
        ]);

    foreach (array_keys($chatModel->getAttributes()) as $field) {
        $page->assertFormFieldExists($field);
    }

    foreach (['id', 'provider', 'provider_status', 'provider_description', 'is_listed', 'created_at', 'updated_at'] as $field) {
        $page->assertFormFieldDisabled($field);
    }

    $page->fillForm([
        'provider_description' => 'Подменённое описание',
        'is_listed' => false,
        'description' => 'Обновлённое описание для пользователя',
    ])->call('save')->assertHasNoFormErrors();

    expect($chatModel->refresh()->provider_description)->toBe('Полное описание модели у провайдера')
        ->and($chatModel->is_listed)->toBeTrue()
        ->and($chatModel->description)->toBe('Обновлённое описание для пользователя');
});
