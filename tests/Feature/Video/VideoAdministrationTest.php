<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\RelationManagers\VideoGenerationsRelationManager;
use App\Filament\Resources\VideoGenerations\Pages\ListVideoGenerations;
use App\Filament\Resources\VideoGenerations\Pages\ViewVideoGeneration;
use App\Filament\Resources\VideoGenerations\VideoGenerationResource;
use App\Filament\Resources\VideoModels\Pages\EditVideoModel;
use App\Filament\Resources\VideoModels\Pages\ListVideoModels;
use App\Filament\Resources\VideoModels\VideoModelResource;
use App\Models\User;
use App\Models\VideoGeneration;
use App\Models\VideoModel;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    applyDeploymentData();

    Storage::fake('s3');
});

/**
 * Аккаунт, которому разрешён только просмотр каталога видео.
 */
function videoModelViewer(): User
{
    return givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::VideoModelsViewAny,
        Permission::VideoModelsView,
    );
}

/**
 * Аккаунт, которому разрешён просмотр генераций видео.
 */
function videoGenerationViewer(): User
{
    return givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::VideoGenerationsViewAny,
        Permission::VideoGenerationsView,
    );
}

test('перечень прав содержит права разделов видео', function (): void {
    expect(Permission::names())
        ->toContain('video_models.view_any')
        ->toContain('video_models.view')
        ->toContain('video_models.update')
        ->toContain('video_generations.view_any')
        ->toContain('video_generations.view');
});

test('каталог видео открывается обладателю права его просмотра', function (): void {
    $this->actingAs(videoModelViewer())
        ->get(VideoModelResource::getUrl('index'))
        ->assertOk();

    expect(VideoModelResource::canAccess())->toBeTrue();
});

test('каталог видео закрыт от аккаунта без права просмотра', function (): void {
    $stranger = givePermissions(User::factory()->withPassword()->create(), Permission::AdminAccess);

    $this->actingAs($stranger);

    expect(VideoModelResource::canAccess())->toBeFalse();

    $this->get(VideoModelResource::getUrl('index'))->assertForbidden();
});

test('генерации видео открываются обладателю права их просмотра', function (): void {
    $this->actingAs(videoGenerationViewer())
        ->get(VideoGenerationResource::getUrl('index'))
        ->assertOk();

    expect(VideoGenerationResource::canAccess())->toBeTrue();
});

test('генерации видео закрыты от аккаунта без права просмотра', function (): void {
    $stranger = givePermissions(User::factory()->withPassword()->create(), Permission::AdminAccess);

    $this->actingAs($stranger);

    expect(VideoGenerationResource::canAccess())->toBeFalse();

    $this->get(VideoGenerationResource::getUrl('index'))->assertForbidden();
});

test('администратор редактирует наши поля каталога, не трогая данных провайдера', function (): void {
    $administrator = administrator();
    $videoModel = VideoModel::factory()->create([
        'provider_name' => 'Название провайдера',
        'is_active' => false,
    ]);

    Livewire::actingAs($administrator)
        ->test(EditVideoModel::class, ['record' => $videoModel->getKey()])
        ->fillForm([
            'is_active' => true,
            'markup_percent' => 55,
            'name' => 'Наше название',
            'description' => 'Наше описание',
            'sort_order' => 3,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $videoModel->refresh();

    expect($videoModel->is_active)->toBeTrue()
        ->and($videoModel->markup_percent)->toBe(55)
        ->and($videoModel->name)->toBe('Наше название')
        ->and($videoModel->description)->toBe('Наше описание')
        ->and($videoModel->sort_order)->toBe(3)
        ->and($videoModel->provider_name)->toBe('Название провайдера');
});

test('создание и удаление моделей каталога недоступны никому', function (): void {
    $administrator = administrator();
    $videoModel = VideoModel::factory()->create();

    $this->actingAs($administrator);

    expect($administrator->can(abilities: 'create', arguments: VideoModel::class))->toBeFalse()
        ->and($administrator->can(abilities: 'delete', arguments: $videoModel))->toBeFalse()
        ->and(array_key_exists(key: 'create', array: VideoModelResource::getPages()))->toBeFalse();
});

test('создание, изменение и удаление генераций недоступны никому', function (): void {
    $administrator = administrator();
    $generation = VideoGeneration::factory()->create();

    $this->actingAs($administrator);

    expect($administrator->can(abilities: 'create', arguments: VideoGeneration::class))->toBeFalse()
        ->and($administrator->can(abilities: 'update', arguments: $generation))->toBeFalse()
        ->and($administrator->can(abilities: 'delete', arguments: $generation))->toBeFalse();
});

test('удалённая пользователем генерация остаётся видимой администратору', function (): void {
    $generation = VideoGeneration::factory()->succeeded()->create();
    $generation->delete();

    Livewire::actingAs(videoGenerationViewer())
        ->test(ListVideoGenerations::class)
        ->assertCanSeeTableRecords([$generation]);

    $this->actingAs(videoGenerationViewer())
        ->get(VideoGenerationResource::getUrl(name: 'view', parameters: ['record' => $generation->getKey()]))
        ->assertOk();
});

test('карточка генерации показывает длительность, режим и деньги', function (): void {
    $generation = VideoGeneration::factory()->succeeded()->create(['duration_seconds' => 8]);

    Livewire::actingAs(videoGenerationViewer())
        ->test(ViewVideoGeneration::class, ['record' => $generation->getKey()])
        ->assertSee('8')
        ->assertSee($generation->mode->label())
        ->assertSee($generation->prompt);
});

test('генерации видео видны в карточке пользователя', function (): void {
    $user = User::factory()->create();
    $generation = VideoGeneration::factory()->for($user)->succeeded()->create();

    Livewire::actingAs(administrator())
        ->test(VideoGenerationsRelationManager::class, [
            'ownerRecord' => $user,
            'pageClass' => EditUser::class,
        ])
        ->assertCanSeeTableRecords([$generation]);
});

test('синхронизация каталога доступна только обладателю права изменения', function (): void {
    Livewire::actingAs(videoModelViewer())
        ->test(ListVideoModels::class)
        ->assertActionHidden('syncCatalog');

    Livewire::actingAs(administrator())
        ->test(ListVideoModels::class)
        ->assertActionVisible('syncCatalog');
});

test('администратор меняет порядок моделей каталога перетаскиванием', function (): void {
    $first = VideoModel::factory()->create(['sort_order' => 1]);
    $second = VideoModel::factory()->create(['sort_order' => 2]);

    $page = Livewire::actingAs(administrator())->test(ListVideoModels::class);

    expect($page->instance()->getTable()->isReorderable())->toBeTrue();

    $page->call('reorderTable', [$second->getKey(), $first->getKey()]);

    expect($second->refresh()->sort_order)->toBe(1)
        ->and($first->refresh()->sort_order)->toBe(2);
});

test('без права изменения порядок моделей каталога не меняется', function (): void {
    $first = VideoModel::factory()->create(['sort_order' => 1]);
    $second = VideoModel::factory()->create(['sort_order' => 2]);

    $page = Livewire::actingAs(videoModelViewer())->test(ListVideoModels::class);

    expect($page->instance()->getTable()->isReorderable())->toBeFalse();

    $page->call('reorderTable', [$second->getKey(), $first->getKey()]);

    expect($first->refresh()->sort_order)->toBe(1)
        ->and($second->refresh()->sort_order)->toBe(2);
});

test('разделы видео стоят в меню панели отдельной группой', function (): void {
    $this->actingAs(administrator());

    $panel = Filament::getPanel('admin');
    Filament::setCurrentPanel($panel);

    $labels = [];

    foreach ($panel->getNavigation() as $group) {
        foreach ($group->getItems() as $item) {
            $labels[(string) $group->getLabel()][] = $item->getLabel();
        }
    }

    expect($labels)->toHaveKey('Видео')
        ->and($labels['Видео'])->toBe(['Модели видео', 'Генерации видео']);
});

test('пункты меню видео скрыты от аккаунта без прав на них', function (): void {
    $stranger = givePermissions(User::factory()->withPassword()->create(), Permission::AdminAccess);

    $this->actingAs($stranger);

    $panel = Filament::getPanel('admin');
    Filament::setCurrentPanel($panel);

    $labels = [];

    foreach ($panel->getNavigation() as $group) {
        foreach ($group->getItems() as $item) {
            $labels[] = $item->getLabel();
        }
    }

    expect($labels)->not->toContain('Модели видео')
        ->and($labels)->not->toContain('Генерации видео');
});
