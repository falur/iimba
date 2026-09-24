<?php

declare(strict_types=1);

use App\Actions\Image\CompleteImageGeneration;
use App\Actions\Image\RunImageGeneration;
use App\Data\Image\ImageModelParameterData;
use App\Enums\ImageGenerationMode;
use App\Enums\ImageParameter;
use App\Enums\MediaGenerationStatus;
use App\Livewire\Image\Images;
use App\Models\ImageGeneration;
use App\Models\ImageModel;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('s3');
    Queue::fake();

    Config::set('fal.key', 'test-key');
    Config::set('fal.queue_url', 'https://queue.fal.test');
    Config::set('fal.proxy', 'http://proxy.test:4888');

    Http::preventStrayRequests();
});

/**
 * Пользователь, прошедший шаг профиля, с балансом в копейках.
 */
function imageSectionUser(int $balance = 100_000): User
{
    return User::factory()->create(['balance' => $balance, 'consent_at' => now()]);
}

/**
 * Ответы провайдера для полного пути генерации.
 */
function fakeSectionProvider(): void
{
    Http::fake([
        'queue.fal.test/*/requests/*/status' => Http::response(['status' => 'COMPLETED']),
        'queue.fal.test/*/requests/*' => Http::response(['images' => [
            ['url' => 'https://storage.fal.test/result.png'],
        ]]),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-42']),
        'storage.fal.test/*' => Http::response(imageBytes(width: 1024, height: 1024)),
    ]);
}

/**
 * Довести генерацию до готового результата так, как это делают задачи очереди.
 */
function completeGeneration(ImageGeneration $generation): ImageGeneration
{
    app(RunImageGeneration::class)->handle($generation->id);
    app(CompleteImageGeneration::class)->handle($generation->id);

    return $generation->refresh();
}

test('раздел открывается из кабинета и требует входа', function (): void {
    $user = imageSectionUser();

    $this->get(route('images.index'))->assertRedirect(route('login'));

    $this->actingAs($user)->get(route('app'))->assertOk()->assertSee(route('images.index'), escape: false);

    // Раздел отложен: содержимое приходит догрузкой, первый ответ отдаёт скелетон.
    expect(deferredPageHtml(route('images.index')))->toContain('Изображения');
});

test('пустая студия объясняет начало работы и доступ к файлам', function (): void {
    $user = imageSectionUser();

    Livewire::actingAs($user)->test(Images::class)
        ->assertSeeText('Всё начинается с идеи')
        ->assertSeeText('Написать промпт')
        ->assertSeeText('Для этого режима пока нет доступных моделей.')
        ->assertSeeText('Файлы доступны всем, у кого есть ссылка');
});

test('первая доступная модель выбрана при открытии вместе с параметрами и ценой', function (): void {
    ImageModel::factory()->create(['sort_order' => 0, 'is_active' => false]);
    ImageModel::factory()->withoutPriceRule()->create(['sort_order' => 1]);
    $other = ImageModel::factory()->create(['sort_order' => 20]);
    $first = ImageModel::factory()->create(['sort_order' => 10, 'markup_percent' => 100]);

    Livewire::actingAs(imageSectionUser())->test(Images::class)
        ->assertSet('imageModelId', $first->id)
        ->assertSet('parameterValues.'.ImageParameter::ImageSize->value, 'square_hd')
        ->assertSet('estimatedPrice', 800)
        ->assertSeeText(Money::format(800))
        ->call('selectModel', $other->id)
        ->set('prompt', 'Мой выбор модели')
        ->assertSet('imageModelId', $other->id);
});

test('смена режима выбирает первую модель этого режима и сбрасывает старые параметры', function (): void {
    $createModel = ImageModel::factory()->create();
    ImageModel::factory()->imageEdit()->create(['sort_order' => 20]);
    $editModel = ImageModel::factory()->imageEdit()->withResolutionMultiplier()->create(['sort_order' => 10]);

    Livewire::actingAs(imageSectionUser())->test(Images::class)
        ->assertSet('imageModelId', $createModel->id)
        ->call('setMode', ImageGenerationMode::ImageEdit->value)
        ->assertSet('imageModelId', $editModel->id)
        ->assertSet('parameterValues', ['resolution' => '1K'])
        ->call('setMode', ImageGenerationMode::TextToImage->value)
        ->assertSet('imageModelId', $createModel->id)
        ->assertSet('parameterValues.'.ImageParameter::ImageSize->value, 'square_hd');
});

test('режим без доступных моделей остаётся без выбранной модели и цены', function (): void {
    ImageModel::factory()->create();

    Livewire::actingAs(imageSectionUser())->test(Images::class)
        ->call('setMode', ImageGenerationMode::ImageEdit->value)
        ->assertSet('imageModelId', null)
        ->assertSet('parameterValues', [])
        ->assertSet('estimatedPrice', null)
        ->assertSeeText('Для этого режима пока нет доступных моделей.');
});

test('смена модели заполняет все её параметры и сбрасывает количество изображений', function (): void {
    $first = ImageModel::factory()->create();
    $second = ImageModel::factory()->create([
        'parameters' => [
            new ImageModelParameterData(name: ImageParameter::ImageSize, values: ['landscape_16_9', 'square_hd']),
            new ImageModelParameterData(name: ImageParameter::OutputFormat, values: ['webp', 'jpeg']),
        ],
    ]);

    $component = Livewire::actingAs(imageSectionUser())->test(Images::class)
        ->set('imagesCount', 2)
        ->call('selectModel', $second->id)
        ->assertSet('parameterValues', ['image_size' => 'landscape_16_9', 'output_format' => 'webp'])
        ->assertSet('imagesCount', 1)
        ->assertDontSee('id="select-clear"', escape: false)
        ->set('parameterValues.image_size', 'square_hd')
        ->set('parameterValues.output_format', 'jpeg')
        ->set('prompt', 'Пейзаж')
        ->assertSet('parameterValues', ['image_size' => 'square_hd', 'output_format' => 'jpeg'])
        ->call('selectModel', $first->id)
        ->call('selectModel', $second->id)
        ->assertSet('parameterValues', ['image_size' => 'landscape_16_9', 'output_format' => 'webp']);

    $component->assertSee('wire:key="image-parameters-'.$second->id.'"', escape: false);
});

test('режим создания проходится от выбора модели до скачивания результата', function (): void {
    fakeSectionProvider();

    $user = imageSectionUser();
    $imageModel = ImageModel::factory()->create([
        'model_code' => 'fal-ai/nano-banana-2',
        'markup_percent' => 100,
        'name' => 'Быстрая модель',
        'description' => 'Быстрое создание иллюстраций',
    ]);

    $component = Livewire::actingAs($user)->test(Images::class)
        ->assertSee('Быстрая модель')
        ->call('selectModel', $imageModel->id)
        ->assertSeeText('Быстрое создание иллюстраций')
        ->assertSet('parameterValues.'.ImageParameter::ImageSize->value, 'square_hd')
        ->set('prompt', 'Кот в скафандре')
        ->call('startGeneration')
        ->assertHasNoErrors();

    $generation = ImageGeneration::query()->firstOrFail();

    expect($generation->status)->toBe(MediaGenerationStatus::Queued)
        ->and($generation->mode)->toBe(ImageGenerationMode::TextToImage);

    $component->assertDispatched('image-generation-started', generationId: $generation->id)
        ->assertDispatched('ts-ui:toast')
        ->assertSee('id="image-generation-'.$generation->id.'"', escape: false)
        ->assertSee('В очереди')
        ->assertDontSeeText('Всё начинается с идеи')
        ->assertSee('Открыть генерацию №'.$generation->id);

    completeGeneration($generation);

    $component->call('openGeneration', $generation->id)
        ->assertSee('Готово')
        ->assertSee(Money::format(800))
        ->assertSee($generation->refresh()->resultImages()->first()?->getUrl() ?? '', escape: false)
        ->assertSeeText('Скачать')
        ->assertSet('showGeneration', true)
        ->call('closeGeneration')
        ->assertSet('generationId', null)
        ->assertSet('showGeneration', false);
});

test('режим изменения принимает загруженный файл и повторно использует готовый результат', function (): void {
    fakeSectionProvider();

    $user = imageSectionUser();
    $textToImage = ImageModel::factory()->create(['model_code' => 'fal-ai/nano-banana-2']);
    $imageEdit = ImageModel::factory()->imageEdit()->create(['model_code' => 'fal-ai/nano-banana-2/edit']);

    $component = Livewire::actingAs($user)->test(Images::class)
        ->call('setMode', ImageGenerationMode::ImageEdit->value)
        ->call('selectModel', $imageEdit->id)
        ->set('prompt', 'Добавить шлем')
        ->set('sourceFile', UploadedFile::fake()->image('источник.png'))
        ->call('startGeneration')
        ->assertHasNoErrors();

    $edited = ImageGeneration::query()->firstOrFail();

    expect($edited->mode)->toBe(ImageGenerationMode::ImageEdit)
        ->and($edited->sourceImage())->not->toBeNull();

    $ready = completeGeneration(ImageGeneration::factory()->create([
        'user_id' => $user->id,
        'image_model_id' => $textToImage->id,
        'status' => MediaGenerationStatus::Queued,
    ]));

    $component->call('reuseGeneration', $ready->id)
        ->assertSet('mode', ImageGenerationMode::ImageEdit->value)
        ->assertSet('sourceGenerationId', $ready->id)
        ->assertSet('imageModelId', $imageEdit->id)
        ->assertDispatched('image-source-selected')
        ->assertSet('showGeneration', false)
        ->call('selectModel', $imageEdit->id)
        ->set('prompt', 'Сделать ярче')
        ->call('startGeneration')
        ->assertHasNoErrors();

    $reused = ImageGeneration::query()->orderByDesc('id')->firstOrFail();

    expect($reused->sourceImage())->not->toBeNull()
        ->and($reused->id)->not->toBe($ready->id);
});

test('исходное изображение показывает предпросмотр и удаляется из формы', function (): void {
    $component = Livewire::actingAs(imageSectionUser())->test(Images::class)
        ->call('setMode', ImageGenerationMode::ImageEdit->value)
        ->assertSeeText('Перетащите изображение сюда')
        ->set('sourceFile', UploadedFile::fake()->image('source.png'))
        ->assertHasNoErrors()
        ->assertSee('alt="Выбранное исходное изображение"', escape: false)
        ->assertSeeText('source.png');

    expect($component->get('sourcePreviewUrl'))->toContain('/preview-file/');

    $component->call('clearSource')
        ->assertSet('sourceFile', null)
        ->assertSet('sourceGenerationId', null)
        ->assertDontSee('alt="Выбранное исходное изображение"', escape: false);
});

test('результат из истории виден в форме и заменяется загрузкой', function (): void {
    fakeSectionProvider();
    $user = imageSectionUser();
    $generation = completeGeneration(ImageGeneration::factory()->create(['user_id' => $user->id]));

    $component = Livewire::actingAs($user)->test(Images::class)
        ->call('reuseGeneration', $generation->id)
        ->assertSee('alt="Выбранное исходное изображение"', escape: false);

    expect($component->get('sourcePreviewUrl'))->toBe($generation->resultImages()->first()?->getUrl());

    $component->set('sourceFile', UploadedFile::fake()->image('replacement.png'))
        ->assertSet('sourceGenerationId', null)
        ->assertSeeText('replacement.png')
        ->call('setMode', ImageGenerationMode::TextToImage->value)
        ->assertSet('sourceFile', null)
        ->assertDontSee('alt="Выбранное исходное изображение"', escape: false);
});

test('неподходящий файл не рендерит предпросмотр и может быть убран', function (): void {
    Livewire::actingAs(imageSectionUser())->test(Images::class)
        ->call('setMode', ImageGenerationMode::ImageEdit->value)
        ->set('sourceFile', UploadedFile::fake()->create('document.pdf', 10, 'application/pdf'))
        ->assertHasErrors('sourceFile')
        ->assertDontSee('alt="Выбранное исходное изображение"', escape: false)
        ->call('clearSource')
        ->assertHasNoErrors();
});

test('предпросмотр не раскрывает чужую генерацию', function (): void {
    fakeSectionProvider();
    $generation = completeGeneration(ImageGeneration::factory()->create());

    $component = Livewire::actingAs(imageSectionUser())->test(Images::class)
        ->call('setMode', ImageGenerationMode::ImageEdit->value)
        ->set('sourceGenerationId', $generation->id);

    expect($component->get('sourcePreviewUrl'))->toBeNull();
    $component->assertDontSee('alt="Выбранное исходное изображение"', escape: false);
});

test('примерная цена пересчитывается при смене количества изображений', function (): void {
    $user = imageSectionUser();
    $imageModel = ImageModel::factory()->create(['markup_percent' => 100]);

    Livewire::actingAs($user)->test(Images::class)
        ->call('selectModel', $imageModel->id)
        ->assertSee(Money::format(800))
        ->set('imagesCount', 3)
        ->assertSee(Money::format(2400));
});

test('отказ показывается формулировкой причины', function (): void {
    $user = imageSectionUser(balance: 200);
    $imageModel = ImageModel::factory()->create(['markup_percent' => 100]);

    Livewire::actingAs($user)->test(Images::class)
        ->call('selectModel', $imageModel->id)
        ->set('prompt', 'Кот в скафандре')
        ->call('startGeneration')
        ->assertHasErrors('prompt')
        ->assertNotDispatched('image-generation-started')
        ->assertNotDispatched('ts-ui:toast');

    expect(ImageGeneration::query()->count())->toBe(0);
});

test('пустой промпт не запускает переход к истории и уведомление об успехе', function (): void {
    $model = ImageModel::factory()->create();

    Livewire::actingAs(imageSectionUser())->test(Images::class)
        ->call('selectModel', $model->id)
        ->call('startGeneration')
        ->assertHasErrors('prompt')
        ->assertNotDispatched('image-generation-started')
        ->assertNotDispatched('ts-ui:toast');

    expect(ImageGeneration::query()->count())->toBe(0);
});

test('генерация в очереди отменяется из раздела, а начатая — нет', function (): void {
    $user = imageSectionUser();
    $queued = ImageGeneration::factory()->create(['user_id' => $user->id]);
    $running = ImageGeneration::factory()->running()->create(['user_id' => $user->id]);

    Livewire::actingAs($user)->test(Images::class)
        ->call('cancelGeneration', $queued->id)
        ->call('cancelGeneration', $running->id);

    expect($queued->refresh()->status)->toBe(MediaGenerationStatus::Cancelled)
        ->and($running->refresh()->status)->toBe(MediaGenerationStatus::Running);
});

test('удаление убирает генерацию из истории вместе с файлами', function (): void {
    fakeSectionProvider();

    $user = imageSectionUser();
    $generation = completeGeneration(ImageGeneration::factory()->create(['user_id' => $user->id]));

    Livewire::actingAs($user)->test(Images::class)
        ->assertSee('Готово')
        ->call('deleteGeneration', $generation->id)
        ->assertDontSee('Готово');

    expect(ImageGeneration::query()->whereKey($generation->id)->exists())->toBeFalse()
        ->and($generation->refresh()->resultImages())->toBeEmpty();
});

test('удаление генерации, названной в адресе, уводит в раздел', function (): void {
    fakeSectionProvider();

    $user = imageSectionUser();
    $generation = completeGeneration(ImageGeneration::factory()->create(['user_id' => $user->id]));

    // Адрес страницы живёт в снимке компонента: оставь его — и следующий
    // запрос Livewire разобрал бы его заново и не нашёл удалённой записи.
    Livewire::actingAs($user)->test(Images::class, ['generation' => $generation])
        ->assertSet('pathGenerationId', $generation->id)
        ->call('deleteGeneration', $generation->id)
        ->assertRedirect(route('images.index'));
});

test('удаление из истории раздела никуда не уводит', function (): void {
    fakeSectionProvider();

    $user = imageSectionUser();
    $generation = completeGeneration(ImageGeneration::factory()->create(['user_id' => $user->id]));

    Livewire::actingAs($user)->test(Images::class)
        ->call('deleteGeneration', $generation->id)
        ->assertNoRedirect();
});

test('чужая генерация отвечает 404', function (): void {
    $user = imageSectionUser();
    $stranger = User::factory()->create(['consent_at' => now()]);
    $foreign = ImageGeneration::factory()->create(['user_id' => $stranger->id]);

    $this->actingAs($user);

    // Владельца проверяет маршрут, поэтому отказ приходит первым ответом:
    // догрузка отложенной страницы показала бы его уже пустым скелетоном.
    $this->get(route('images.show', ['generation' => $foreign->id]))
        ->assertNotFound()
        ->assertDontSee('Страница загружается');

    Livewire::actingAs($user)->test(Images::class)
        ->call('openGeneration', $foreign->id)
        ->assertNotFound();

    Livewire::actingAs($user)->test(Images::class)
        ->call('deleteGeneration', $foreign->id)
        ->assertNotFound();

    expect($foreign->refresh()->trashed())->toBeFalse();
});

test('своя генерация открывается по прямому адресу', function (): void {
    $user = imageSectionUser();
    $generation = ImageGeneration::factory()->create(['user_id' => $user->id, 'prompt' => 'Кот в скафандре']);

    $this->actingAs($user);

    expect(deferredPageHtml(route('images.show', ['generation' => $generation->id])))
        ->toContain('Кот в скафандре');
});

test('списание за генерацию в истории операций ведёт на неё ссылкой', function (): void {
    fakeSectionProvider();

    $user = imageSectionUser();
    $user->name = 'Пётр';
    $user->save();

    $generation = completeGeneration(ImageGeneration::factory()->create(['user_id' => $user->id]));

    $this->actingAs($user);

    expect(deferredPageHtml(route('transactions')))
        ->toContain(route('images.show', ['generation' => $generation->id]));
});

test('история изображений разбита на страницы и прежние генерации доступны переходом', function (): void {
    $user = User::factory()->create();
    $model = ImageModel::factory()->create();

    ImageGeneration::factory()
        ->count(25)
        ->for($user)
        ->for($model, 'imageModel')
        ->sequence(fn (Sequence $sequence): array => [
            'prompt' => 'Генерация номер '.$sequence->index,
        ])
        ->create();

    $this->actingAs($user);

    Livewire::test(Images::class)
        ->assertSee('Генерация номер 24')
        ->assertDontSee('Генерация номер 0')
        ->call('gotoPage', 2)
        ->assertSee('Генерация номер 0')
        ->assertDontSee('Генерация номер 24');
});
