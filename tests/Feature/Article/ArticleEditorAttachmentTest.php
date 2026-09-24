<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Filament\Resources\Articles\Pages\CreateArticle;
use App\Models\User;
use App\Support\ArticleAttachments;
use Filament\Forms\Components\FileUpload;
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

/**
 * Поле картинки предпоказа из формы записки.
 */
function articlePreviewImageField(Testable $page): FileUpload
{
    $field = collect($page->instance()->getSchema('form')?->getFlatComponents() ?? [])
        ->first(static fn (mixed $component): bool => $component instanceof FileUpload);

    expect($field)->toBeInstanceOf(FileUpload::class);

    return $field;
}

test('обе двери в каталог вложений заперты одним правилом', function (): void {
    // Каталог один, а дверей в него несколько: приём картинки от AI-клиента,
    // форма административной части и редактор полного текста. Правило шире
    // у одной из них означало бы, что запертой осталась только другая.
    $page = articleCreatePage();
    $editor = articleBodyEditor($page);
    $preview = articlePreviewImageField($page);

    $types = array_keys(ArticleAttachments::ALLOWED_TYPES);
    $maxKilobytes = intdiv(num1: ArticleAttachments::MAX_BYTES, num2: 1024);

    expect($types)->toContain('image/svg+xml')
        ->and($editor->getFileAttachmentsAcceptedFileTypes())->toBe($types)
        ->and($editor->getFileAttachmentsMaxSize())->toBe($maxKilobytes)
        ->and($preview->getAcceptedFileTypes())->toBe($types)
        ->and($preview->getMaxSize())->toBe($maxKilobytes);
});

test('перечень форматов подсказки строится из самого правила приёма', function (): void {
    // Перечень называют пользователю пять мест, а правило приёма одно.
    // Подсказка, разошедшаяся с правилом, обещает не то, что приём выполняет.
    expect(ArticleAttachments::allowedFormats())->toBe('png, jpeg, webp, gif и svg');

    articleCreatePage()->assertSee('Принимаются png, jpeg, webp, gif и svg до 10 МБ.');
});

test('вложение чужого типа редактор в каталог не кладёт', function (string $contents): void {
    // Имя файла тут называет картинку, а содержимое — нет, и решает
    // содержимое. Чужая разметка со вложенным `<svg>` попадает сюда
    // не случайно: утилита разбора содержимого называет её картинкой,
    // а правило приёма — нет, и редактор обязан ответить правилом.
    $page = articleCreatePage();
    $editor = articleBodyEditor($page);

    $page->set('componentFileAttachments.data.body', UploadedFile::fake()->createWithContent('shema.svg', $contents));

    $url = $page->instance()->getSchemaComponent($editor->getKey())->saveUploadedFileAttachmentAndGetUrl();

    expect($url)->toBeNull()
        ->and(Storage::disk('s3')->files(ArticleAttachments::DIRECTORY))->toBeEmpty();
})->with('содержимое, картинкой не являющееся');

test('вложение SVG редактор принимает наравне с растровыми', function (string $contents): void {
    // SVG — обычный формат картинки, и правило приёма его не исключает:
    // схема в нём весит килобайты там, где растр весил бы мегабайты.
    // Пустая строка или комментарий перед корневым элементом уводят утилиту
    // разбора содержимого в «просто текст» — картинкой разметка от этого быть
    // не перестаёт, и дверь редактора обязана отвечать тем же, чем отвечает
    // приём от AI-клиента.
    $page = articleCreatePage();
    $editor = articleBodyEditor($page);

    $page->set('componentFileAttachments.data.body', UploadedFile::fake()->createWithContent('shema.svg', $contents));

    $url = $page->instance()->getSchemaComponent($editor->getKey())->saveUploadedFileAttachmentAndGetUrl();

    expect($url)->toBeString()
        ->and((string) $url)->toEndWith('.svg');

    $path = app(ArticleAttachments::class)->pathFor((string) $url);

    expect($path)->not->toBeNull()
        ->and(app(ArticleAttachments::class)->exists((string) $path))->toBeTrue()
        ->and(Storage::disk('s3')->get((string) $path))->toBe($contents);
})->with('векторная картинка');

test('отказ вложению редактор называет пользователю', function (): void {
    // Отказ приходит к браузеру пустым ответом, и сам редактор на него молчит:
    // разметка вставки не появляется, строка состояния остаётся на загрузке,
    // а пользователь остаётся без объяснения. Уведомление панели — то место,
    // где отказ виден, не трогая разметку пакета.
    $page = articleCreatePage();
    $editor = articleBodyEditor($page);

    $page->set('componentFileAttachments.data.body', UploadedFile::fake()->create('zapiska.txt', 10, 'text/plain'))
        ->call('callSchemaComponentMethod', $editor->getKey(), 'saveUploadedFileAttachmentAndGetUrl')
        ->assertNotified();

    expect(Storage::disk('s3')->files(ArticleAttachments::DIRECTORY))->toBeEmpty();
});

test('настоящее векторное вложение уведомлением об отказе не сопровождается', function (string $contents): void {
    // Отказ настоящей картинке — это не только потерянная вставка, но и
    // уведомление, утверждающее, что svg принимается. Оно и поймает дверь,
    // разошедшуюся с правилом приёма.
    $page = articleCreatePage();
    $editor = articleBodyEditor($page);

    $page->set('componentFileAttachments.data.body', UploadedFile::fake()->createWithContent('shema.svg', $contents))
        ->call('callSchemaComponentMethod', $editor->getKey(), 'saveUploadedFileAttachmentAndGetUrl')
        ->assertNotNotified();

    expect(Storage::disk('s3')->files(ArticleAttachments::DIRECTORY))->toHaveCount(1);
})->with('векторная картинка');

test('принятое вложение уведомлением об отказе не сопровождается', function (): void {
    $page = articleCreatePage();
    $editor = articleBodyEditor($page);

    $page->set('componentFileAttachments.data.body', UploadedFile::fake()->image('shema.png'))
        ->call('callSchemaComponentMethod', $editor->getKey(), 'saveUploadedFileAttachmentAndGetUrl')
        ->assertNotNotified();
});

test('имя вложения строит приложение, а расширение берёт из типа файла', function (): void {
    // Тип берётся из самих байтов: ни имя файла, ни заявленный браузером тип
    // ничего не подтверждают, поэтому файл здесь настоящий, а имя у него
    // неверное.
    $page = articleCreatePage();
    $editor = articleBodyEditor($page);

    $page->set('componentFileAttachments.data.body', UploadedFile::fake()->createWithContent('shema.png.txt', imageBytes(width: 4, height: 4)));

    $url = $page->instance()->getSchemaComponent($editor->getKey())->saveUploadedFileAttachmentAndGetUrl();

    expect($url)->toBeString()
        ->and((string) $url)->toEndWith('.png')
        ->and((string) $url)->not->toContain('.txt');
});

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
