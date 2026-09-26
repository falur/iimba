<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Resources\Articles\Pages\CreateArticle;
use App\Filament\Resources\Articles\Pages\EditArticle;
use App\Filament\Resources\Articles\Pages\ListArticles;
use App\Models\Article;
use App\Models\User;
use App\Support\ArticleAttachments;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('s3');
    applyDeploymentData();
});

/**
 * Подписи пунктов меню панели для текущего аккаунта.
 *
 * @return array<int, string>
 */
function articlePanelNavigationLabels(): array
{
    $panel = Filament::getPanel('admin');
    Filament::setCurrentPanel($panel);

    $labels = [];

    foreach ($panel->getNavigation() as $group) {
        foreach ($group->getItems() as $item) {
            $labels[] = $item->getLabel();
        }
    }

    return $labels;
}

/**
 * Аккаунт с правами раздела записок.
 */
function articleEditor(Permission ...$permissions): User
{
    return givePermissions(
        User::factory()->withPassword()->create(),
        Permission::AdminAccess,
        ...$permissions,
    );
}

/**
 * Временная картинка, положенная так же, как её кладёт загрузка формы.
 */
function uploadedAttachment(): string
{
    return app(ArticleAttachments::class)->store(contents: imageBytes(width: 24, height: 24), extension: 'png');
}

test('раздел записок открывается аккаунту с правом и виден в меню панели', function (): void {
    $article = Article::factory()->create(['title' => 'Первая записка']);

    $user = articleEditor(Permission::ArticlesViewAny, Permission::ArticlesView);

    $this->actingAs($user);

    expect(ArticleResource::canAccess())->toBeTrue()
        ->and(articlePanelNavigationLabels())->toContain('Записки');

    $this->get(ArticleResource::getUrl('index'))->assertOk();

    Livewire::actingAs($user)
        ->test(ListArticles::class)
        ->assertCanSeeTableRecords([$article])
        ->assertSeeText('Первая записка')
        ->assertSeeText('Опубликована');
});

test('раздел записок скрыт от аккаунта без права и в меню не появляется', function (): void {
    $user = articleEditor(Permission::UsersViewAny);

    $this->actingAs($user);

    expect(ArticleResource::canAccess())->toBeFalse()
        ->and(articlePanelNavigationLabels())->not->toContain('Записки');

    $this->get(ArticleResource::getUrl('index'))->assertForbidden();
});

test('черновик виден в списке отдельным состоянием', function (): void {
    $draft = Article::factory()->draft()->create(['title' => 'Черновик записки']);

    $user = articleEditor(Permission::ArticlesViewAny, Permission::ArticlesView);

    Livewire::actingAs($user)
        ->test(ListArticles::class)
        ->assertCanSeeTableRecords([$draft])
        ->assertSeeText('Черновик');
});

test('администратор заводит записку: адрес строится из заголовка, картинка переезжает в медиатеку', function (): void {
    $user = articleEditor(
        Permission::ArticlesViewAny,
        Permission::ArticlesView,
        Permission::ArticlesCreate,
    );

    $preview = uploadedAttachment();

    Livewire::actingAs($user)
        ->test(CreateArticle::class)
        ->fillForm([
            'title' => 'Моя записка',
            'slug' => null,
            'preview_text' => 'Короткое описание',
            'preview_image_path' => [$preview],
            'body' => 'Текст записки',
            'is_published' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $article = Article::query()->firstOrFail();

    expect($article->slug)->toBe('moya-zapiska')
        ->and($article->isPublished())->toBeTrue()
        ->and($article->previewImage())->not->toBeNull()
        ->and(app(ArticleAttachments::class)->exists($preview))->toBeFalse();
});

test('картинка предпоказа чужого типа формой не принимается', function (): void {
    // Правило приёма у каталога вложений одно, и форма проверяет ровно его:
    // файл вне перечня типов не принимает ни одна из дверей.
    $user = articleEditor(
        Permission::ArticlesViewAny,
        Permission::ArticlesView,
        Permission::ArticlesCreate,
    );

    Livewire::actingAs($user)
        ->test(CreateArticle::class)
        ->fillForm([
            'title' => 'Моя записка',
            'preview_text' => 'Короткое описание',
            'preview_image_path' => UploadedFile::fake()->create('zapiska.txt', 10, 'text/plain'),
            'body' => 'Текст записки',
            'is_published' => true,
        ])
        ->call('create')
        ->assertHasFormErrors(['preview_image_path']);

    expect(Article::query()->count())->toBe(0)
        ->and(Storage::disk('s3')->files(ArticleAttachments::DIRECTORY))->toBeEmpty();
});

test('картинка предпоказа в SVG формой принимается наравне с растровыми', function (string $contents): void {
    // Пустая строка или комментарий перед корневым элементом уводят утилиту
    // разбора содержимого в «просто текст», и проверка типа средствами формы
    // отвергала бы настоящую картинку. Форма спрашивает правило приёма,
    // а не средства формы, поэтому отвечает тем же, чем точка MCP.
    $user = articleEditor(
        Permission::ArticlesViewAny,
        Permission::ArticlesView,
        Permission::ArticlesCreate,
    );

    Livewire::actingAs($user)
        ->test(CreateArticle::class)
        ->fillForm([
            'title' => 'Моя записка',
            'slug' => null,
            'preview_text' => 'Короткое описание',
            'preview_image_path' => UploadedFile::fake()->createWithContent('cover.svg', $contents),
            'body' => 'Текст записки',
            'is_published' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $article = Article::query()->firstOrFail();

    expect($article->previewImage())->not->toBeNull()
        ->and($article->previewImage()?->file_name)->toEndWith('.svg')
        ->and($article->previewImage()?->mime_type)->toBe('image/svg+xml');
})->with('векторная картинка');

test('содержимое, картинкой не являющееся, формой не принимается под именем картинки', function (string $contents): void {
    // Чужая разметка со вложенным `<svg>` — обратная ошибка той же утилиты
    // разбора: картинкой она её называет, а правило приёма — нет. Имя файла
    // тут обещает картинку, и поверить ему форма не должна.
    $user = articleEditor(
        Permission::ArticlesViewAny,
        Permission::ArticlesView,
        Permission::ArticlesCreate,
    );

    Livewire::actingAs($user)
        ->test(CreateArticle::class)
        ->fillForm([
            'title' => 'Моя записка',
            'slug' => null,
            'preview_text' => 'Короткое описание',
            'preview_image_path' => UploadedFile::fake()->createWithContent('cover.svg', $contents),
            'body' => 'Текст записки',
            'is_published' => true,
        ])
        ->call('create')
        ->assertHasFormErrors(['preview_image_path' => 'Такой тип картинки не принимается. Допустимы png, jpeg, webp, gif и svg. Тип берётся из содержимого файла, а не из его имени.']);

    expect(Article::query()->count())->toBe(0)
        ->and(Storage::disk('s3')->files(ArticleAttachments::DIRECTORY))->toBeEmpty();
})->with('содержимое, картинкой не являющееся');

test('расширение картинки предпоказа берётся из типа файла, а не от клиента', function (): void {
    $user = articleEditor(
        Permission::ArticlesViewAny,
        Permission::ArticlesView,
        Permission::ArticlesCreate,
    );

    Livewire::actingAs($user)
        ->test(CreateArticle::class)
        ->fillForm([
            'title' => 'Моя записка',
            'slug' => null,
            'preview_text' => 'Короткое описание',
            'preview_image_path' => UploadedFile::fake()->image('cover.jpeg'),
            'body' => 'Текст записки',
            'is_published' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Article::query()->firstOrFail()->previewImage()?->file_name)
        ->toEndWith('.jpg');
});

test('записка без картинки предпоказа формой не сохраняется', function (): void {
    $user = articleEditor(
        Permission::ArticlesViewAny,
        Permission::ArticlesView,
        Permission::ArticlesCreate,
    );

    Livewire::actingAs($user)
        ->test(CreateArticle::class)
        ->fillForm([
            'title' => 'Моя записка',
            'preview_text' => 'Короткое описание',
            'preview_image_path' => null,
            'body' => 'Текст записки',
            'is_published' => true,
        ])
        ->call('create')
        ->assertHasFormErrors(['preview_image_path']);

    expect(Article::query()->count())->toBe(0);
});

test('вставленное в текст изображение при сохранении переезжает к записке', function (): void {
    $user = articleEditor(
        Permission::ArticlesViewAny,
        Permission::ArticlesView,
        Permission::ArticlesCreate,
    );

    $attachments = app(ArticleAttachments::class);
    $inserted = uploadedAttachment();

    Livewire::actingAs($user)
        ->test(CreateArticle::class)
        ->fillForm([
            'title' => 'Записка с картинкой',
            'preview_text' => 'Короткое описание',
            'preview_image_path' => [uploadedAttachment()],
            'body' => 'Текст ![Схема]('.$attachments->url($inserted).') дальше',
            'is_published' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $article = Article::query()->firstOrFail();

    expect($article->bodyImages())->toHaveCount(1)
        ->and($article->body)->not->toContain(ArticleAttachments::DIRECTORY)
        ->and($attachments->exists($inserted))->toBeFalse();
});

test('администратор снимает записку с публикации и возвращает её обратно', function (): void {
    $user = articleEditor(
        Permission::ArticlesViewAny,
        Permission::ArticlesView,
        Permission::ArticlesUpdate,
    );

    $article = Article::factory()->create();
    $article->addMediaFromDisk(uploadedAttachment(), 's3')->toMediaCollection(Article::PREVIEW_COLLECTION);

    Livewire::actingAs($user)
        ->test(EditArticle::class, ['record' => $article->getKey()])
        ->assertFormSet(['is_published' => true])
        ->fillForm(['is_published' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($article->refresh()->isPublished())->toBeFalse();

    Livewire::actingAs($user)
        ->test(EditArticle::class, ['record' => $article->getKey()])
        ->fillForm(['is_published' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($article->refresh()->isPublished())->toBeTrue()
        ->and($article->previewImage())->not->toBeNull();
});

test('удаление записки из панели уносит её картинки', function (): void {
    $user = articleEditor(
        Permission::ArticlesViewAny,
        Permission::ArticlesView,
        Permission::ArticlesDelete,
    );

    $article = Article::factory()->create();
    $article->addMediaFromDisk(uploadedAttachment(), 's3')->toMediaCollection(Article::PREVIEW_COLLECTION);

    $path = $article->previewImage()?->getPathRelativeToRoot();

    Livewire::actingAs($user)
        ->test(ListArticles::class)
        ->callAction(TestAction::make('delete')->table($article));

    expect(Article::query()->count())->toBe(0)
        ->and(Storage::disk('s3')->exists((string) $path))->toBeFalse();
});
