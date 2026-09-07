<?php

declare(strict_types=1);

use App\Enums\ImageGenerationStatus;
use App\Enums\Permission;
use App\Filament\Resources\ImageGenerations\ImageGenerationResource;
use App\Filament\Resources\ImageGenerations\Pages\ListImageGenerations;
use App\Filament\Resources\ImageGenerations\Pages\ViewImageGeneration;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\RelationManagers\ImageGenerationsRelationManager;
use App\Models\ImageGeneration;
use App\Models\ImageModel;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    applyDeploymentData();

    Storage::fake('s3');
});

/**
 * Аккаунт, которому разрешён только просмотр генераций.
 */
function imageGenerationViewer(): User
{
    return givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::ImageGenerationsViewAny,
        Permission::ImageGenerationsView,
    );
}

test('раздел открывается обладателю права его просмотра', function (): void {
    $this->actingAs(imageGenerationViewer())
        ->get(ImageGenerationResource::getUrl('index'))
        ->assertOk();

    expect(ImageGenerationResource::canAccess())->toBeTrue();
});

test('раздел закрыт от аккаунта без права просмотра', function (): void {
    $user = givePermissions(User::factory()->withPassword()->create(), Permission::AdminAccess);

    $this->actingAs($user);

    expect(ImageGenerationResource::canAccess())->toBeFalse();

    $this->get(ImageGenerationResource::getUrl('index'))->assertForbidden();
});

test('создание, изменение и удаление генераций недоступны никому', function (): void {
    $administrator = administrator();
    $generation = ImageGeneration::factory()->create();

    $this->actingAs($administrator);

    expect($administrator->can('create', ImageGeneration::class))->toBeFalse()
        ->and($administrator->can('update', $generation))->toBeFalse()
        ->and($administrator->can('delete', $generation))->toBeFalse()
        ->and(array_keys(ImageGenerationResource::getPages()))->toBe(['index', 'view']);
});

test('в карточке генерации видны параметры, промпт, стоимость и статус', function (): void {
    $this->actingAs(administrator());

    $imageModel = ImageModel::factory()->create(['model_code' => 'fal-ai/nano-banana-2']);
    $generation = ImageGeneration::factory()->succeeded()->create([
        'image_model_id' => $imageModel->id,
        'prompt' => 'Кот в скафандре',
        'provider_cost' => 400,
        'charged_amount' => 800,
    ]);

    Livewire::test(ViewImageGeneration::class, ['record' => $generation->getKey()])
        ->assertOk()
        ->assertSee('Кот в скафандре')
        ->assertSee('fal-ai/nano-banana-2')
        ->assertSee('Готово')
        ->assertSee('Размер изображения: square_hd')
        ->assertSee('4,00 ₽')
        ->assertSee('8,00 ₽');
});

test('список фильтруется по пользователю, модели и статусу', function (): void {
    $this->actingAs(administrator());

    $owner = User::factory()->create();
    $stranger = User::factory()->create();

    $wanted = ImageGeneration::factory()->succeeded()->create([
        'user_id' => $owner->id,
        'prompt' => 'Нужная генерация',
    ]);
    $other = ImageGeneration::factory()->failed()->create([
        'user_id' => $stranger->id,
        'prompt' => 'Чужая генерация',
    ]);

    Livewire::test(ListImageGenerations::class)
        ->assertCanSeeTableRecords([$wanted, $other])
        ->filterTable('user_id', $owner->id)
        ->assertCanSeeTableRecords([$wanted])
        ->assertCanNotSeeTableRecords([$other])
        ->resetTableFilters()
        ->filterTable('status', ImageGenerationStatus::Failed->value)
        ->assertCanSeeTableRecords([$other])
        ->assertCanNotSeeTableRecords([$wanted]);
});

test('в карточке генерации виден фактический счёт провайдера, расхождение и дата сверки', function (): void {
    $this->actingAs(administrator());

    $reconciled = ImageGeneration::factory()->succeeded()->reconciled(800)->create([
        'markup_percent' => 100,
        'provider_cost' => 400,
        'charged_amount' => 800,
    ]);

    Livewire::test(ViewImageGeneration::class, ['record' => $reconciled->getKey()])
        ->assertOk()
        ->assertSee('Факт провайдера')
        ->assertSee('8,00 ₽')
        ->assertSee('+8,00 ₽');

    $unreconciled = ImageGeneration::factory()->succeeded()->create();

    Livewire::test(ViewImageGeneration::class, ['record' => $unreconciled->getKey()])
        ->assertOk()
        ->assertSee('не сверена');
});

test('фильтр расхождения оставляет только сверенные генерации с ненулевой разницей', function (): void {
    $this->actingAs(administrator());

    $withDifference = ImageGeneration::factory()->succeeded()->reconciled(800)->create([
        'markup_percent' => 100,
        'provider_cost' => 400,
        'charged_amount' => 800,
        'prompt' => 'Разошлась с провайдером',
    ]);

    $belowThreshold = ImageGeneration::factory()->succeeded()->reconciled(420)->create([
        'markup_percent' => 100,
        'provider_cost' => 400,
        'charged_amount' => 800,
        'prompt' => 'Разошлась на копейки',
    ]);

    $withoutDifference = ImageGeneration::factory()->succeeded()->reconciled(400)->create([
        'markup_percent' => 100,
        'provider_cost' => 400,
        'charged_amount' => 800,
        'prompt' => 'Сошлась с провайдером',
    ]);

    $unreconciled = ImageGeneration::factory()->succeeded()->create(['prompt' => 'Ещё не сверена']);

    Livewire::test(ListImageGenerations::class)
        ->assertCanSeeTableRecords([$withDifference, $belowThreshold, $withoutDifference, $unreconciled])
        ->filterTable('difference')
        ->assertCanSeeTableRecords([$withDifference, $belowThreshold])
        ->assertCanNotSeeTableRecords([$withoutDifference, $unreconciled]);
});

test('удалённая пользователем генерация остаётся видимой администратору', function (): void {
    $this->actingAs(administrator());

    $generation = ImageGeneration::factory()->succeeded()->create(['prompt' => 'Удалённая генерация']);
    $generation->delete();

    Livewire::test(ListImageGenerations::class)
        ->assertCanSeeTableRecords([$generation]);

    Livewire::test(ViewImageGeneration::class, ['record' => $generation->getKey()])
        ->assertOk()
        ->assertSee('Удалённая генерация');
});

test('в карточке пользователя виден список его генераций', function (): void {
    $this->actingAs(administrator());

    $owner = User::factory()->create();
    $own = ImageGeneration::factory()->succeeded()->create(['user_id' => $owner->id, 'prompt' => 'Своя генерация']);
    $foreign = ImageGeneration::factory()->create(['prompt' => 'Чужая генерация']);

    Livewire::test(EditUser::class, ['record' => $owner->getKey()])
        ->assertOk();

    Livewire::test(ImageGenerationsRelationManager::class, [
        'ownerRecord' => $owner,
        'pageClass' => EditUser::class,
    ])
        ->assertCanSeeTableRecords([$own])
        ->assertCanNotSeeTableRecords([$foreign]);
});

test('пункт меню генераций скрыт от аккаунта без права на раздел', function (): void {
    $user = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::RolesViewAny,
    );

    $this->actingAs($user)
        ->get('/admin')
        ->assertOk()
        ->assertDontSeeText('Генерации изображений');
});

test('список генераций показывает выбранные колонки и просмотр иконкой', function (): void {
    $this->actingAs(administrator());
    $page = Livewire::test(ListImageGenerations::class);

    expect(array_keys($page->instance()->getTable()->getColumns()))->toBe([
        'created_at', 'user.email', 'imageModel.model_code', 'status',
        'provider_cost', 'charged_amount', 'provider_actual_cost', 'deleted_at', 'mode',
    ]);
    expect($page->instance()->getTable()->getAction('view')->isIconButton())->toBeTrue();
});

test('подробности генерации содержат идентификатор провайдера, начало и наценку', function (): void {
    $this->actingAs(administrator());
    $generation = ImageGeneration::factory()->succeeded()->create([
        'provider_request_id' => 'provider-request-details-123',
        'started_at' => '2026-09-01 12:34:56',
        'markup_percent' => 137,
    ]);

    Livewire::test(ViewImageGeneration::class, ['record' => $generation->getKey()])
        ->assertSee('provider-request-details-123')
        ->assertSee('01.09.2026 12:34:56')
        ->assertSee('137')
        ->assertSee('ID пользователя')
        ->assertSee('Обновлена');
});
