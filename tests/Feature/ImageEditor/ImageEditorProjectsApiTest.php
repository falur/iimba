<?php

declare(strict_types=1);

use App\Actions\Image\ListUserImageEditorProjects;
use App\Models\ImageEditorProject;
use App\Models\User;

/**
 * Аккаунт с заполненным профилем.
 */
function projectsUser(): User
{
    return User::factory()->create();
}

/**
 * Документ сцены с узнаваемым объектом внутри.
 */
function sceneDocument(string $objectId = 'первый'): string
{
    return json_encode(['objects' => [['id' => $objectId]]], JSON_THROW_ON_ERROR);
}

test('контур проектов недоступен без входа', function (string $method, string $uri): void {
    $this->json(method: $method, uri: $uri)->assertUnauthorized();
})->with([
    'страница проектов' => ['GET', '/app/image-editor/projects'],
    'создание проекта' => ['POST', '/app/image-editor/projects'],
    'чтение проекта' => ['GET', '/app/image-editor/projects/1'],
    'сохранение документа' => ['PUT', '/app/image-editor/projects/1'],
    'переименование' => ['PATCH', '/app/image-editor/projects/1'],
    'удаление' => ['DELETE', '/app/image-editor/projects/1'],
]);

test('чужой проект недостижим и отвечает 404 наравне с несуществующим', function (string $method, string $route): void {
    $stranger = ImageEditorProject::factory()->create();

    $this->actingAs(projectsUser())
        ->json(method: $method, uri: route($route, ['project' => $stranger->id]), data: [
            'name' => 'подмена',
            'document' => sceneDocument(),
        ])
        ->assertNotFound();

    expect(ImageEditorProject::query()->whereKey($stranger->id)->exists())->toBeTrue();
})->with([
    'чтение' => ['GET', 'image-editor.projects.show'],
    'сохранение документа' => ['PUT', 'image-editor.projects.update'],
    'переименование' => ['PATCH', 'image-editor.projects.rename'],
    'удаление' => ['DELETE', 'image-editor.projects.destroy'],
]);

test('страница отдаёт только свои проекты, свежие сверху и без документа', function (): void {
    $user = projectsUser();

    ImageEditorProject::factory()
        ->for($user)
        ->updatedAt('2026-09-19 10:00:00')
        ->create(['name' => 'ранняя работа']);
    ImageEditorProject::factory()
        ->for($user)
        ->updatedAt('2026-09-20 10:00:00')
        ->create(['name' => 'свежая работа']);
    ImageEditorProject::factory()->create(['name' => 'чужая работа']);

    $this->actingAs($user)
        ->getJson(route('image-editor.projects.index'))
        ->assertOk()
        ->assertJsonCount(count: 2, key: 'projects')
        ->assertJsonPath('projects.0.name', 'свежая работа')
        ->assertJsonPath('projects.1.name', 'ранняя работа')
        ->assertJsonPath('nextCursor', null)
        ->assertJsonMissingPath('projects.0.document');
});

test('страница проектов режется курсором', function (): void {
    $user = projectsUser();

    ImageEditorProject::factory()
        ->for($user)
        ->count(ListUserImageEditorProjects::PER_PAGE + 1)
        ->create();

    $firstPage = $this->actingAs($user)
        ->getJson(route('image-editor.projects.index'))
        ->assertOk()
        ->assertJsonCount(count: ListUserImageEditorProjects::PER_PAGE, key: 'projects');

    expect($firstPage->json('nextCursor'))->toBeString();

    $this->actingAs($user)
        ->getJson(route('image-editor.projects.index', ['cursor' => $firstPage->json('nextCursor')]))
        ->assertOk()
        ->assertJsonCount(count: 1, key: 'projects')
        ->assertJsonPath('nextCursor', null);
});

test('создание заводит проект обратившегося с именем и документом', function (): void {
    $user = projectsUser();

    $response = $this->actingAs($user)
        ->postJson(route('image-editor.projects.store'), [
            'name' => 'Изображение от 21.09.2026',
            'document' => sceneDocument(),
        ])
        ->assertCreated()
        ->assertJsonPath('name', 'Изображение от 21.09.2026');

    $project = ImageEditorProject::query()->findOrFail($response->json('id'));

    expect($project->user_id)->toBe($user->id)
        ->and(json_decode($project->document, true, 512, JSON_THROW_ON_ERROR))
        ->toBe(json_decode(sceneDocument(), true, 512, JSON_THROW_ON_ERROR));
});

test('чтение отдаёт имя, документ и дату изменения', function (): void {
    $user = projectsUser();
    $project = ImageEditorProject::factory()
        ->for($user)
        ->withDocument(sceneDocument('надпись'))
        ->create(['name' => 'плакат']);

    $response = $this->actingAs($user)
        ->getJson(route('image-editor.projects.show', ['project' => $project->id]))
        ->assertOk()
        ->assertJsonPath('id', $project->id)
        ->assertJsonPath('name', 'плакат');

    expect(json_decode((string) $response->json('document'), true, 512, JSON_THROW_ON_ERROR))
        ->toBe(json_decode(sceneDocument('надпись'), true, 512, JSON_THROW_ON_ERROR))
        ->and($response->json('updatedAt'))->not->toBeNull();
});

test('сохранение заменяет документ и двигает дату изменения', function (): void {
    $user = projectsUser();
    $project = ImageEditorProject::factory()
        ->for($user)
        ->withDocument(sceneDocument('первый'))
        ->updatedAt('2026-09-19 10:00:00')
        ->create();

    $response = $this->actingAs($user)
        ->putJson(route('image-editor.projects.update', ['project' => $project->id]), [
            'document' => sceneDocument('второй'),
        ])
        ->assertOk();

    $project->refresh();

    expect(json_decode($project->document, true, 512, JSON_THROW_ON_ERROR))
        ->toBe(json_decode(sceneDocument('второй'), true, 512, JSON_THROW_ON_ERROR))
        ->and($project->updated_at?->toDateTimeString())->toBeGreaterThan('2026-09-19 10:00:00')
        ->and($response->json('updatedAt'))->not->toBeNull();
});

test('переименование меняет имя и отвечает строкой списка', function (): void {
    $user = projectsUser();
    $project = ImageEditorProject::factory()->for($user)->create(['name' => 'Без названия']);

    $this->actingAs($user)
        ->patchJson(route('image-editor.projects.rename', ['project' => $project->id]), [
            'name' => 'Афиша концерта',
        ])
        ->assertOk()
        ->assertJsonPath('id', $project->id)
        ->assertJsonPath('name', 'Афиша концерта');

    expect($project->refresh()->name)->toBe('Афиша концерта');
});

test('удаление уносит проект', function (): void {
    $user = projectsUser();
    $project = ImageEditorProject::factory()->for($user)->create();

    $this->actingAs($user)
        ->deleteJson(route('image-editor.projects.destroy', ['project' => $project->id]))
        ->assertNoContent();

    expect(ImageEditorProject::query()->whereKey($project->id)->exists())->toBeFalse();
});

test('пустое имя не принимается ни при создании, ни при переименовании', function (): void {
    $user = projectsUser();
    $project = ImageEditorProject::factory()->for($user)->create(['name' => 'прежнее']);

    $this->actingAs($user)
        ->postJson(route('image-editor.projects.store'), [
            'name' => '',
            'document' => sceneDocument(),
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('name');

    $this->actingAs($user)
        ->patchJson(route('image-editor.projects.rename', ['project' => $project->id]), ['name' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('name');

    expect($project->refresh()->name)->toBe('прежнее')
        ->and(ImageEditorProject::query()->count())->toBe(1);
});

test('документ сверх предела не принимается ни при создании, ни при сохранении', function (): void {
    $user = projectsUser();
    $project = ImageEditorProject::factory()
        ->for($user)
        ->withDocument(sceneDocument('первый'))
        ->create();

    $tooLarge = json_encode(
        str_repeat(string: 'a', times: ImageEditorProject::MAX_DOCUMENT_BYTES),
        JSON_THROW_ON_ERROR,
    );

    $this->actingAs($user)
        ->postJson(route('image-editor.projects.store'), ['name' => 'тяжёлая', 'document' => $tooLarge])
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('document');

    $this->actingAs($user)
        ->putJson(route('image-editor.projects.update', ['project' => $project->id]), ['document' => $tooLarge])
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('document');

    expect(json_decode($project->refresh()->document, true, 512, JSON_THROW_ON_ERROR))
        ->toBe(json_decode(sceneDocument('первый'), true, 512, JSON_THROW_ON_ERROR))
        ->and(ImageEditorProject::query()->count())->toBe(1);
});

test('неразбираемый документ не принимается ни при создании, ни при сохранении', function (): void {
    $user = projectsUser();
    $project = ImageEditorProject::factory()
        ->for($user)
        ->withDocument(sceneDocument('первый'))
        ->create();

    $this->actingAs($user)
        ->postJson(route('image-editor.projects.store'), ['name' => 'тест', 'document' => 'не json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('document');

    $this->actingAs($user)
        ->putJson(route('image-editor.projects.update', ['project' => $project->id]), ['document' => 'не json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrorFor('document');

    expect(json_decode($project->refresh()->document, true, 512, JSON_THROW_ON_ERROR))
        ->toBe(json_decode(sceneDocument('первый'), true, 512, JSON_THROW_ON_ERROR))
        ->and(ImageEditorProject::query()->count())->toBe(1);
});
