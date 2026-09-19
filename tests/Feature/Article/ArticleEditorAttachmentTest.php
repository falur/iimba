<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Filament\Resources\Articles\Pages\CreateArticle;
use App\Models\User;
use App\Support\ArticleAttachments;
use Filament\Forms\Components\MarkdownEditor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/**
 * Вставка изображения в редакторе идёт мимо отправки формы: браузер загружает
 * файл отдельным обращением и получает адрес, который тут же встаёт в разметку.
 * Ломается этот путь молча — форма сохраняется, а картинки в тексте просто нет,
 * поэтому он закрыт отдельными проверками.
 */
beforeEach(function (): void {
    Storage::fake('s3');
    applyDeploymentData();
});

/**
 * Страница создания записки от имени аккаунта с правами раздела.
 */
function articleCreatePage(): Testable
{
    $user = givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        Permission::ArticlesViewAny,
        Permission::ArticlesView,
        Permission::ArticlesCreate,
    );

    return Livewire::actingAs($user)->test(CreateArticle::class);
}

/**
 * Markdown-редактор полного текста из формы записки.
 */
function articleBodyEditor(Testable $page): MarkdownEditor
{
    $editor = collect($page->instance()->getSchema('form')?->getFlatComponents() ?? [])
        ->first(static fn (mixed $component): bool => $component instanceof MarkdownEditor);

    expect($editor)->toBeInstanceOf(MarkdownEditor::class);

    return $editor;
}

test('редактор объявляет браузеру, что вложения принимаются', function (): void {
    // Кнопка вложения рисуется по этим двум значениям. Погаснув, она исчезает
    // из панели редактора, и вставить картинку становится нечем.
    $page = articleCreatePage();
    $editor = articleBodyEditor($page);

    expect($editor->hasFileAttachments())->toBeTrue()
        ->and(collect($editor->getToolbarButtons())->flatten()->all())->toContain('attachFiles');
});

test('редактор кладёт вложение во временный каталог того же диска, что и медиатека', function (): void {
    $page = articleCreatePage();
    $editor = articleBodyEditor($page);

    expect($editor->getFileAttachmentsDiskName())->toBe(app(ArticleAttachments::class)->diskName())
        ->and($editor->getFileAttachmentsDirectory())->toBe(ArticleAttachments::DIRECTORY);
});

test('загруженное в редакторе изображение возвращается адресом для разметки', function (): void {
    $page = articleCreatePage();
    $editor = articleBodyEditor($page);

    $page->set('componentFileAttachments.data.body', UploadedFile::fake()->image('shema.png'));

    $url = $page->instance()->getSchemaComponent($editor->getKey())->saveUploadedFileAttachmentAndGetUrl();

    expect($url)->toBeString();

    $path = app(ArticleAttachments::class)->pathFor((string) $url);

    expect($path)->not->toBeNull()
        ->and(app(ArticleAttachments::class)->exists((string) $path))->toBeTrue();
});

test('браузерный вызов сохранения вложения доходит до компонента', function (): void {
    // Редактор зовёт метод компонента через `callSchemaComponentMethod`.
    // Закрытый или переименованный метод оборвал бы вставку на этом шаге.
    $page = articleCreatePage();
    $editor = articleBodyEditor($page);

    $page->set('componentFileAttachments.data.body', UploadedFile::fake()->image('shema.png'))
        ->call('callSchemaComponentMethod', $editor->getKey(), 'saveUploadedFileAttachmentAndGetUrl')
        ->assertOk();

    expect(Storage::disk('s3')->files(ArticleAttachments::DIRECTORY))->toHaveCount(1);
});
