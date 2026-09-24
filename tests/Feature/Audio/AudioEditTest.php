<?php

declare(strict_types=1);

use App\Actions\Audio\CompleteAudioGeneration;
use App\Actions\Audio\DeleteAudioGeneration;
use App\Actions\Audio\ListAvailableAudioModels;
use App\Actions\Audio\RunAudioGeneration;
use App\Actions\Audio\StartAudioGeneration;
use App\Data\Audio\AudioGenerationRequestData;
use App\Data\Audio\AudioPriceRuleData;
use App\Enums\AudioDurationSource;
use App\Enums\AudioDurationUnit;
use App\Enums\AudioKind;
use App\Enums\AudioOperation;
use App\Enums\AudioPriceFormula;
use App\Enums\AudioRangeForm;
use App\Enums\AudioTrack;
use App\Enums\BalanceOperationType;
use App\Enums\MediaGenerationFailureReason;
use App\Enums\MediaGenerationStatus;
use App\Livewire\Audio\Audios;
use App\Models\AudioGeneration;
use App\Models\AudioModel;
use App\Models\BalanceOperation;
use App\Models\User;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Testing\File as TestingFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileIsTooBig;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

beforeEach(function (): void {
    Storage::fake('s3');
    Queue::fake();

    Config::set('fal.key', 'test-key');
    Config::set('fal.queue_url', 'https://queue.fal.test');
    Config::set('fal.platform_url', 'https://fal.test');
    Config::set('fal.proxy', 'http://proxy.test:4888');
    Config::set('billing.usd_rate_kopecks', 10000);
    Config::set('billing.media_hold_lifetime_minutes', 120);

    Http::preventStrayRequests();
});

/**
 * Настоящая запись заданной длительности для загрузки.
 */
function editSourceUpload(int $seconds = 30): UploadedFile
{
    $path = sys_get_temp_dir().'/audio-edit-'.uniqid().'.mp3';

    exec(command: sprintf(
        'ffmpeg -hide_banner -loglevel error -f lavfi -i anullsrc=r=44100:cl=mono -t %d -y %s 2>&1',
        $seconds,
        escapeshellarg($path),
    ), result_code: $exitCode);

    expect($exitCode)->toBe(0);

    return new UploadedFile(path: $path, originalName: 'трек.mp3', test: true);
}

/**
 * Та же настоящая запись, но загрузкой формы: компонент принимает файл
 * только фейковой загрузкой Livewire — обычный `UploadedFile` она не берёт.
 */
function editSourceFormUpload(int $seconds = 30): TestingFile
{
    return UploadedFile::fake()->createWithContent(
        name: 'запись.mp3',
        content: (string) file_get_contents(editSourceUpload($seconds)->getPathname()),
    );
}

/**
 * Ответы провайдера: один файл результата у обычных операций.
 */
function fakeEditResponses(): void
{
    Http::fake([
        'queue.fal.test/*/requests/*/status' => Http::response(['status' => 'COMPLETED']),
        'queue.fal.test/*/requests/*' => Http::response(['audio' => ['url' => 'https://storage.fal.test/result.mp3']]),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-edit', 'status' => 'IN_QUEUE']),
        'storage.fal.test/*' => Http::response(audioBytes()),
    ]);
}

/**
 * Ответы провайдера для разделения на дорожки: файл на каждую дорожку
 * со своим именем.
 */
function fakeSplitResponses(): void
{
    Http::fake([
        'queue.fal.test/*/requests/*/status' => Http::response(['status' => 'COMPLETED']),
        'queue.fal.test/*/requests/*' => Http::response([
            'vocals' => ['url' => 'https://storage.fal.test/vocals.mp3'],
            'drums' => ['url' => 'https://storage.fal.test/drums.mp3'],
            'bass' => ['url' => 'https://storage.fal.test/bass.mp3'],
        ]),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-split', 'status' => 'IN_QUEUE']),
        // Каждой дорожке — свой ответ: тело фейка читается один раз, и общий
        // ответ на все три скачивания отдал бы пустые файлы.
        'storage.fal.test/*' => fn (): PromiseInterface => Http::response(audioBytes()),
    ]);
}

/**
 * Запуск изменения записи выбранной операцией.
 */
function startAudioEdit(
    AudioModel $model,
    ?User $user = null,
    string $prompt = 'сделай трек спокойнее',
    ?int $rangeStart = null,
    ?int $rangeEnd = null,
    int $seconds = 30,
): AudioGeneration {
    $user ??= User::factory()->create(['balance' => 1_000_000]);

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(
            audioModelId: $model->id,
            prompt: $model->acceptsPrompt() ? $prompt : '',
            sourceFile: editSourceUpload($seconds),
            rangeStartSeconds: $rangeStart,
            rangeEndSeconds: $rangeEnd,
        ),
    );

    expect($result->isStarted)->toBeTrue();

    return AudioGeneration::query()->findOrFail($result->generationId);
}

test('каждая операция изменения проходит общий поток до готового файла', function (AudioOperation $operation): void {
    fakeEditResponses();

    $model = AudioModel::factory()->audioEdit($operation)->create([
        'markup_percent' => 100,
        'provider_unit_price' => 100_000,
    ]);

    $generation = startAudioEdit($model);

    expect($generation->kind)->toBe(AudioKind::AudioEdit)
        ->and($generation->duration_seconds)->toBe(30)
        ->and($generation->held_amount)->toBe(60_00)
        ->and($generation->sourceAudio())->not->toBeNull();

    app(RunAudioGeneration::class)->handle($generation->id);

    $generation->refresh();
    $generation->status = MediaGenerationStatus::Running;
    $generation->save();

    app(CompleteAudioGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Succeeded)
        ->and($generation->charged_amount)->toBe(60_00)
        ->and($generation->hasResult())->toBeTrue();
})->with([
    'переделка' => [AudioOperation::Rework],
    'продление' => [AudioOperation::Extend],
    'очистка' => [AudioOperation::Clean],
]);

test('разделение прикрепляет дорожки с именами и списывает один раз', function (): void {
    fakeSplitResponses();

    $model = AudioModel::factory()->audioEdit(AudioOperation::Split)->create([
        'model_code' => 'fal-ai/demucs',
        'markup_percent' => 100,
        'provider_unit_price' => 100_000,
    ]);

    $generation = startAudioEdit(model: $model, seconds: 20);

    app(RunAudioGeneration::class)->handle($generation->id);

    // Перечень дорожек обязан уйти массивом: строкой провайдер его отклонит,
    // и разделение перестанет работать целиком.
    Http::assertSent(function (Request $request): bool {
        if ($request->method() !== 'POST' || ! str_contains(haystack: $request->url(), needle: 'fal-ai/demucs')) {
            return false;
        }

        $body = $request->data();

        return ($body['stems'] ?? null) === ['vocals', 'drums', 'bass', 'guitar', 'piano', 'other']
            && ($body['output_format'] ?? null) === 'mp3';
    });

    $generation->refresh();
    $generation->status = MediaGenerationStatus::Running;
    $generation->save();

    app(CompleteAudioGeneration::class)->handle($generation->id);

    $generation->refresh();
    $tracks = $generation->resultTracks();

    expect($generation->status)->toBe(MediaGenerationStatus::Succeeded)
        ->and($generation->hasTracks())->toBeTrue()
        ->and($tracks)->toHaveCount(3)
        ->and($tracks->pluck('name')->all())->toBe([
            AudioTrack::Vocals->label(),
            AudioTrack::Drums->label(),
            AudioTrack::Bass->label(),
        ])
        ->and($generation->resultAudio())->toBeNull()
        ->and($generation->charged_amount)->toBe(40_00)
        ->and($generation->balanceOperations()->where('type', BalanceOperationType::Charge)->count())->toBe(1);
});

test('дорожка в чужом формате сохраняется перекодированной в mp3', function (): void {
    $wav = audioResultWav();
    $contents = (string) file_get_contents($wav);
    unlink($wav);

    Http::fake([
        'queue.fal.test/*/requests/*/status' => Http::response(['status' => 'COMPLETED']),
        'queue.fal.test/*/requests/*' => Http::response([
            'vocals' => ['url' => 'https://storage.fal.test/vocals.wav'],
            'drums' => ['url' => 'https://storage.fal.test/drums.wav'],
        ]),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-split', 'status' => 'IN_QUEUE']),
        'storage.fal.test/*' => fn (): PromiseInterface => Http::response($contents),
    ]);

    $model = AudioModel::factory()->audioEdit(AudioOperation::Split)->create();
    $generation = startAudioEdit(model: $model, seconds: 20);

    app(RunAudioGeneration::class)->handle($generation->id);

    $generation->refresh();
    $generation->status = MediaGenerationStatus::Running;
    $generation->save();

    app(CompleteAudioGeneration::class)->handle($generation->id);

    $tracks = $generation->refresh()->resultTracks();

    expect($generation->status)->toBe(MediaGenerationStatus::Succeeded)
        ->and($tracks)->toHaveCount(2);

    // Имя дорожки обещает mp3 так же, как имя одиночного результата,
    // а формат ответа провайдер выбирает сам.
    foreach ($tracks as $track) {
        expect($track->file_name)->toEndWith('.mp3')
            ->and($track->mime_type)->toBe('audio/mpeg')
            ->and(storedMediaFormat($track))->toBe('mp3');
    }
});

test('нечитаемая дорожка не сохраняется, а генерация завершается отказом с полным возвратом', function (): void {
    Http::fake([
        'queue.fal.test/*/requests/*/status' => Http::response(['status' => 'COMPLETED']),
        'queue.fal.test/*/requests/*' => Http::response([
            'vocals' => ['url' => 'https://storage.fal.test/vocals.mp3'],
            'drums' => ['url' => 'https://storage.fal.test/drums.mp3'],
        ]),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-split', 'status' => 'IN_QUEUE']),
        // Код ответа и размер тела в порядке, но медиафайла в теле нет.
        'storage.fal.test/*' => fn (): PromiseInterface => Http::response(str_repeat('вовсе не звук ', 100)),
    ]);

    $model = AudioModel::factory()->audioEdit(AudioOperation::Split)->create();
    $user = User::factory()->create(['balance' => 1_000_000]);
    $generation = startAudioEdit(model: $model, user: $user, seconds: 20);

    app(RunAudioGeneration::class)->handle($generation->id);

    $generation->refresh();
    $generation->status = MediaGenerationStatus::Running;
    $generation->save();

    app(CompleteAudioGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Failed)
        ->and($generation->failure_reason)->toBe(MediaGenerationFailureReason::DownloadFailed)
        ->and($generation->resultTracks())->toHaveCount(0)
        ->and($generation->charged_amount)->toBeNull()
        ->and($user->refresh()->balance)->toBe(1_000_000);
});

test('имя файла дорожки строит приложение, а не ключ ответа провайдера', function (): void {
    // Ключ ответа — любая строка стороны, которой приложение не доверяет
    // в вопросе формата: ключ с собственным расширением дал бы `vocals.wav.mp3`.
    Http::fake([
        'queue.fal.test/*/requests/*/status' => Http::response(['status' => 'COMPLETED']),
        'queue.fal.test/*/requests/*' => Http::response([
            'vocals.wav' => ['url' => 'https://storage.fal.test/vocals.wav'],
            'drums' => ['url' => 'https://storage.fal.test/drums.mp3'],
        ]),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-split', 'status' => 'IN_QUEUE']),
        'storage.fal.test/*' => fn (): PromiseInterface => Http::response(audioBytes()),
    ]);

    $model = AudioModel::factory()->audioEdit(AudioOperation::Split)->create();
    $generation = startAudioEdit(model: $model, seconds: 20);

    app(RunAudioGeneration::class)->handle($generation->id);

    $generation->refresh();
    $generation->status = MediaGenerationStatus::Running;
    $generation->save();

    app(CompleteAudioGeneration::class)->handle($generation->id);

    expect($generation->refresh()->resultTracks()->pluck('file_name')->all())
        ->toBe(['track-1.mp3', 'drums.mp3']);
});

test('сорвавшееся прикрепление дорожек не оставляет временных файлов', function (): void {
    fakeSplitResponses();

    $model = AudioModel::factory()->audioEdit(AudioOperation::Split)->create();
    $generation = startAudioEdit(model: $model, seconds: 20);

    app(RunAudioGeneration::class)->handle($generation->id);

    $generation->refresh();
    $generation->status = MediaGenerationStatus::Running;
    $generation->save();

    // Медиатека отказывает на первой же дорожке, когда скачаны уже все три:
    // убраны обязаны быть все, а не только та, на которой сорвалось.
    Config::set('media-library.max_file_size', 1);

    $before = glob(sys_get_temp_dir().'/fal-media-*');

    expect(static fn (): mixed => app(CompleteAudioGeneration::class)->handle($generation->id))
        ->toThrow(FileIsTooBig::class);

    expect(glob(sys_get_temp_dir().'/fal-media-*'))->toBe($before);
});

test('скачивание дорожек делит общий срок на все, а не берёт полный на каждую', function (): void {
    $timeouts = [];

    Http::fake([
        'queue.fal.test/*/requests/*/status' => Http::response(['status' => 'COMPLETED']),
        'queue.fal.test/*/requests/*' => Http::response([
            'vocals' => ['url' => 'https://storage.fal.test/vocals.mp3'],
            'drums' => ['url' => 'https://storage.fal.test/drums.mp3'],
            'bass' => ['url' => 'https://storage.fal.test/bass.mp3'],
        ]),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-split', 'status' => 'IN_QUEUE']),
        'storage.fal.test/*' => function (Request $request, array $options) use (&$timeouts): PromiseInterface {
            $timeouts[] = $options['timeout'];

            return Http::response(audioBytes());
        },
    ]);

    Config::set('fal.timeouts.download', 180);

    $model = AudioModel::factory()->audioEdit(AudioOperation::Split)->create();
    $generation = startAudioEdit(model: $model, seconds: 20);

    app(RunAudioGeneration::class)->handle($generation->id);

    $generation->refresh();
    $generation->status = MediaGenerationStatus::Running;
    $generation->save();

    // Считаем только скачивание результата: срок задачи опроса посчитан
    // по одному скачиванию, и все дорожки обязаны уложиться в него вместе.
    $timeouts = [];

    app(CompleteAudioGeneration::class)->handle($generation->id);

    expect($generation->refresh()->resultTracks())->toHaveCount(3)
        ->and($timeouts)->toBe([60, 60, 60])
        ->and(array_sum($timeouts))->toBeLessThanOrEqual(180);
});

test('удаление разделения убирает и дорожки, и исходный файл', function (): void {
    fakeSplitResponses();

    $model = AudioModel::factory()->audioEdit(AudioOperation::Split)->create([
        'markup_percent' => 100,
        'provider_unit_price' => 100_000,
    ]);

    $generation = startAudioEdit(model: $model, seconds: 20);

    app(RunAudioGeneration::class)->handle($generation->id);

    $generation->refresh();
    $generation->status = MediaGenerationStatus::Running;
    $generation->save();

    app(CompleteAudioGeneration::class)->handle($generation->id);

    $generation->refresh();

    $paths = $generation->resultTracks()
        ->map(static fn (Media $track): string => $track->getPathRelativeToRoot())
        ->all();
    $paths[] = (string) $generation->sourceAudio()?->getPathRelativeToRoot();

    expect($paths)->toHaveCount(4);

    app(DeleteAudioGeneration::class)->handle($generation);

    $trashed = AudioGeneration::withTrashed()->findOrFail($generation->id);

    expect($trashed->resultTracks())->toHaveCount(0)
        ->and($trashed->hasTracks())->toBeFalse()
        ->and($trashed->sourceAudio())->toBeNull();

    foreach ($paths as $path) {
        Storage::disk('s3')->assertMissing($path);
    }
});

test('поля пары уходят провайдеру именами своей модели', function (AudioRangeForm $form, string $startField, string $endField): void {
    fakeEditResponses();

    $model = AudioModel::factory()->audioEdit(AudioOperation::Extend)->create([
        'model_code' => 'fal-ai/extend-test',
        'range_form' => $form,
        'range_start_field' => $startField,
        'range_end_field' => $endField,
    ]);

    $generation = startAudioEdit(model: $model, rangeStart: 4, rangeEnd: 9);

    expect($generation->range_start_seconds)->toBe(4)
        ->and($generation->range_end_seconds)->toBe(9);

    app(RunAudioGeneration::class)->handle($generation->id);

    Http::assertSent(function (Request $request) use ($startField, $endField): bool {
        if ($request->method() !== 'POST' || ! str_contains(haystack: $request->url(), needle: 'fal-ai/extend-test')) {
            return false;
        }

        return data_get($request->data(), $startField) === 4 && data_get($request->data(), $endField) === 9;
    });
})->with([
    'достройка' => [AudioRangeForm::Extension, 'extend_before_duration', 'extend_after_duration'],
    'участок вложенным объектом' => [AudioRangeForm::Segment, 'segment.start_s', 'segment.end_s'],
]);

test('операциям очистки и разделения текст не нужен', function (AudioOperation $operation): void {
    fakeEditResponses();

    $model = AudioModel::factory()->audioEdit($operation)->create();
    $generation = startAudioEdit(model: $model, prompt: '');

    expect($model->acceptsPrompt())->toBeFalse()
        ->and($model->requiresPrompt())->toBeFalse()
        ->and($generation->prompt)->toBe('')
        ->and($generation->prompt_characters)->toBe(0);
})->with([
    'очистка' => [AudioOperation::Clean],
    'разделение' => [AudioOperation::Split],
]);

test('перечень моделей сужается выбранной операцией', function (): void {
    $rework = AudioModel::factory()->audioEdit(AudioOperation::Rework)->create();
    $split = AudioModel::factory()->audioEdit(AudioOperation::Split)->create();

    $models = app(ListAvailableAudioModels::class);

    expect(collect($models->handle(kind: AudioKind::AudioEdit, operation: AudioOperation::Rework))->pluck('id')->all())
        ->toBe([$rework->id])
        ->and(collect($models->handle(kind: AudioKind::AudioEdit, operation: AudioOperation::Split))->pluck('id')->all())
        ->toBe([$split->id]);
});

test('форма изменения аудио выбирает операцию и меняет вместе с ней модели', function (): void {
    $rework = AudioModel::factory()->audioEdit(AudioOperation::Rework)->create();
    $clean = AudioModel::factory()->audioEdit(AudioOperation::Clean)->create();

    Livewire::actingAs(User::factory()->create(['balance' => 1_000_000]))
        ->test(Audios::class)
        ->call('setKind', AudioKind::AudioEdit->value)
        ->assertSet('operation', AudioOperation::Rework->value)
        ->assertSet('audioModelId', $rework->id)
        ->assertSee('Переделать по описанию')
        ->assertSee('Разобрать на дорожки')
        ->assertSeeHtmlInOrder(['Что сделать с записью', 'id="audio-model-label"'])
        ->call('setOperation', AudioOperation::Clean->value)
        ->assertSet('operation', AudioOperation::Clean->value)
        ->assertSet('audioModelId', $clean->id)
        ->assertSeeHtml('id="audio-source"')
        ->assertDontSeeHtml('id="audio-prompt"');
});

test('длительность у видов с исходным файлом не спрашивается', function (): void {
    // Схема провайдера поле длительности у таких моделей объявляет, но выбирать
    // там нечего: в цену и в запрос идёт длительность самого файла.
    $model = AudioModel::factory()->audioEdit(AudioOperation::Rework)->create([
        'duration_field' => 'seconds_total',
        'duration_unit' => AudioDurationUnit::Seconds,
        'duration_min' => 1,
        'duration_max' => 380,
    ]);

    expect($model->offersDuration())->toBeTrue()
        ->and($model->offersDurationChoice())->toBeFalse();

    Livewire::actingAs(User::factory()->create(['balance' => 1_000_000]))
        ->test(Audios::class)
        ->call('setKind', AudioKind::AudioEdit->value)
        ->call('setOperation', AudioOperation::Rework->value)
        ->assertSet('audioModelId', $model->id)
        ->assertDontSeeHtml('id="audio-duration"');
});

test('порождающие звук виды поле длительности сохраняют', function (): void {
    $music = AudioModel::factory()->music()->create();

    expect($music->offersDurationChoice())->toBeTrue();

    Livewire::actingAs(User::factory()->create(['balance' => 1_000_000]))
        ->test(Audios::class)
        ->call('setKind', AudioKind::Music->value)
        ->assertSet('audioModelId', $music->id)
        ->assertSeeHtml('id="audio-duration"');
});

test('форма продления показывает пару полей с подписями своей формы', function (AudioRangeForm $form, string $startLabel, string $endLabel): void {
    $model = AudioModel::factory()->audioEdit(AudioOperation::Extend)->create([
        'range_form' => $form,
        'range_start_field' => 'start',
        'range_end_field' => 'end',
    ]);

    Livewire::actingAs(User::factory()->create(['balance' => 1_000_000]))
        ->test(Audios::class)
        ->call('setKind', AudioKind::AudioEdit->value)
        ->call('setOperation', AudioOperation::Extend->value)
        ->assertSet('audioModelId', $model->id)
        ->assertSeeHtml('id="audio-range-start"')
        ->assertSeeHtml('id="audio-range-end"')
        ->assertSee($startLabel)
        ->assertSee($endLabel);
})->with([
    'достройка' => [AudioRangeForm::Extension, 'Достроить до начала, с', 'Достроить после конца, с'],
    'участок' => [AudioRangeForm::Segment, 'Начало участка, с', 'Конец участка, с'],
]);

test('число пары вне допустимого объясняется на своём поле', function (): void {
    AudioModel::factory()->audioEdit(AudioOperation::Extend)->create([
        'range_form' => AudioRangeForm::Extension,
        'range_start_field' => 'extend_before_duration',
        'range_end_field' => 'extend_after_duration',
    ]);

    Livewire::actingAs(User::factory()->create(['balance' => 1_000_000]))
        ->test(Audios::class)
        ->call('setKind', AudioKind::AudioEdit->value)
        ->call('setOperation', AudioOperation::Extend->value)
        ->set('prompt', 'продли спокойно')
        ->set('sourceFile', UploadedFile::fake()->create(name: 'запись.mp3', kilobytes: 10, mimeType: 'audio/mpeg'))
        ->set('rangeStartSeconds', 0)
        ->set('rangeEndSeconds', 99_999_999_999)
        ->call('startGeneration')
        ->assertHasErrors(['rangeEndSeconds' => 'max'])
        ->assertHasNoErrors('rangeStartSeconds');

    expect(AudioGeneration::query()->count())->toBe(0)
        ->and(BalanceOperation::query()->count())->toBe(0);
});

test('карточка генерации показывает дорожки отдельными плеерами', function (): void {
    fakeSplitResponses();

    $user = User::factory()->create(['balance' => 1_000_000]);
    $model = AudioModel::factory()->audioEdit(AudioOperation::Split)->create();
    $generation = startAudioEdit(model: $model, user: $user);

    app(RunAudioGeneration::class)->handle($generation->id);

    $generation->refresh();
    $generation->status = MediaGenerationStatus::Running;
    $generation->save();

    app(CompleteAudioGeneration::class)->handle($generation->id);

    Livewire::actingAs($user)
        ->test(Audios::class)
        ->call('openGeneration', $generation->id)
        ->assertSee('Дорожки')
        ->assertSee(AudioTrack::Vocals->label())
        ->assertSee(AudioTrack::Drums->label());
});

test('у модели, которой провайдер берёт за заказанную работу, цена считается парой чисел', function (
    AudioRangeForm $form,
    int $rangeStart,
    int $rangeEnd,
    int $amount,
): void {
    fakeEditResponses();

    $model = AudioModel::factory()->audioEdit(AudioOperation::Extend)->create([
        'duration_source' => AudioDurationSource::Range,
        'range_form' => $form,
        'range_start_field' => 'start',
        'range_end_field' => 'end',
        'markup_percent' => 100,
        'provider_unit_price' => 100_000,
    ]);

    $generation = startAudioEdit(model: $model, rangeStart: $rangeStart, rangeEnd: $rangeEnd, seconds: 30);

    // Длительность записи остаётся видна пользователю, но в счёт идёт
    // заказанная парой работа — так же, как её считает провайдер.
    expect($generation->duration_seconds)->toBe(30)
        ->and($generation->held_amount)->toBe($amount);

    app(RunAudioGeneration::class)->handle($generation->id);

    $generation->refresh();
    $generation->status = MediaGenerationStatus::Running;
    $generation->save();

    app(CompleteAudioGeneration::class)->handle($generation->id);

    expect($generation->refresh()->charged_amount)->toBe($amount);
})->with([
    'достройка двух секунд' => [AudioRangeForm::Extension, 0, 2, 4_00],
    'достройка с обеих сторон' => [AudioRangeForm::Extension, 1, 2, 6_00],
    'участок в одну секунду' => [AudioRangeForm::Segment, 1, 2, 2_00],
]);

test('модель, считающая по паре чисел, не запускается без заказанной работы', function (
    AudioRangeForm $form,
    int $rangeStart,
    int $rangeEnd,
    string $field,
    string $rule,
): void {
    AudioModel::factory()->audioEdit(AudioOperation::Extend)->create([
        'duration_source' => AudioDurationSource::Range,
        'range_form' => $form,
        'range_start_field' => 'start',
        'range_end_field' => 'end',
    ]);

    Livewire::actingAs(User::factory()->create(['balance' => 1_000_000]))
        ->test(Audios::class)
        ->call('setKind', AudioKind::AudioEdit->value)
        ->call('setOperation', AudioOperation::Extend->value)
        ->set('prompt', 'продли спокойно')
        ->set('sourceFile', UploadedFile::fake()->create(name: 'запись.mp3', kilobytes: 10, mimeType: 'audio/mpeg'))
        ->set('rangeStartSeconds', $rangeStart)
        ->set('rangeEndSeconds', $rangeEnd)
        ->call('startGeneration')
        ->assertHasErrors([$field => $rule]);

    expect(AudioGeneration::query()->count())->toBe(0)
        ->and(BalanceOperation::query()->count())->toBe(0);
})->with([
    'достройка нулевой длины' => [AudioRangeForm::Extension, 0, 0, 'rangeEndSeconds', 'min'],
    'участок нулевой длины' => [AudioRangeForm::Segment, 2, 2, 'rangeEndSeconds', 'gt'],
    'участок наоборот' => [AudioRangeForm::Segment, 5, 2, 'rangeEndSeconds', 'gt'],
]);

test('модель с ценой за генерацию без заказанной работы тоже не запускается', function (): void {
    AudioModel::factory()->audioEdit(AudioOperation::Extend)->create([
        'price_rule' => new AudioPriceRuleData(
            formula: AudioPriceFormula::PerGeneration,
            expectedUnit: 'audios',
            expectedUnitPrice: 100_000,
        ),
        'provider_billing_unit' => 'audios',
        'provider_unit_price' => 100_000,
        'range_form' => AudioRangeForm::Extension,
        'range_start_field' => 'start',
        'range_end_field' => 'end',
    ]);

    Livewire::actingAs(User::factory()->create(['balance' => 1_000_000]))
        ->test(Audios::class)
        ->call('setKind', AudioKind::AudioEdit->value)
        ->call('setOperation', AudioOperation::Extend->value)
        ->set('prompt', 'продли спокойно')
        ->set('sourceFile', UploadedFile::fake()->create(name: 'запись.mp3', kilobytes: 10, mimeType: 'audio/mpeg'))
        ->set('rangeStartSeconds', 0)
        ->set('rangeEndSeconds', 0)
        ->call('startGeneration')
        ->assertHasErrors(['rangeEndSeconds' => 'min']);

    expect(AudioGeneration::query()->count())->toBe(0)
        ->and(BalanceOperation::query()->count())->toBe(0);
});

test('заказанная работа снимает отказ и у модели с ценой за генерацию', function (): void {
    fakeEditResponses();

    $model = AudioModel::factory()->audioEdit(AudioOperation::Extend)->create([
        'price_rule' => new AudioPriceRuleData(
            formula: AudioPriceFormula::PerGeneration,
            expectedUnit: 'audios',
            expectedUnitPrice: 100_000,
        ),
        'provider_billing_unit' => 'audios',
        'provider_unit_price' => 100_000,
        'range_form' => AudioRangeForm::Extension,
        'range_start_field' => 'start',
        'range_end_field' => 'end',
    ]);

    Livewire::actingAs(User::factory()->create(['balance' => 1_000_000]))
        ->test(Audios::class)
        ->call('setKind', AudioKind::AudioEdit->value)
        ->call('setOperation', AudioOperation::Extend->value)
        ->assertSet('audioModelId', $model->id)
        ->set('prompt', 'продли спокойно')
        ->set('sourceFile', editSourceFormUpload(seconds: 5))
        ->set('rangeStartSeconds', 0)
        ->set('rangeEndSeconds', 2)
        ->call('startGeneration')
        ->assertHasNoErrors(['rangeStartSeconds', 'rangeEndSeconds']);

    expect(AudioGeneration::query()->count())->toBe(1);
});

test('отказ по паре чисел называет поле так, как оно подписано в форме', function (
    AudioRangeForm $form,
    int $rangeStart,
    int $rangeEnd,
    string $name,
): void {
    AudioModel::factory()->audioEdit(AudioOperation::Extend)->create([
        'duration_source' => AudioDurationSource::Range,
        'range_form' => $form,
        'range_start_field' => 'start',
        'range_end_field' => 'end',
    ]);

    Livewire::actingAs(User::factory()->create(['balance' => 1_000_000]))
        ->test(Audios::class)
        ->call('setKind', AudioKind::AudioEdit->value)
        ->call('setOperation', AudioOperation::Extend->value)
        ->set('prompt', 'продли спокойно')
        ->set('sourceFile', UploadedFile::fake()->create(name: 'запись.mp3', kilobytes: 10, mimeType: 'audio/mpeg'))
        ->set('rangeStartSeconds', $rangeStart)
        ->set('rangeEndSeconds', $rangeEnd)
        ->call('startGeneration')
        ->assertHasErrors('rangeEndSeconds')
        ->assertSeeText($name)
        ->assertDontSeeText('второе число');
})->with([
    'достройка' => [AudioRangeForm::Extension, 0, 0, 'достройка после конца'],
    'участок' => [AudioRangeForm::Segment, 2, 2, 'конец участка'],
]);

test('числовые поля пары ограничены сверху и в разметке', function (): void {
    AudioModel::factory()->audioEdit(AudioOperation::Extend)->create([
        'range_form' => AudioRangeForm::Extension,
        'range_start_field' => 'start',
        'range_end_field' => 'end',
    ]);

    Livewire::actingAs(User::factory()->create(['balance' => 1_000_000]))
        ->test(Audios::class)
        ->call('setKind', AudioKind::AudioEdit->value)
        ->call('setOperation', AudioOperation::Extend->value)
        ->assertSeeHtml('id="audio-range-start" type="number" wire:model.live.debounce.500ms="rangeStartSeconds" min="0" max="86400"')
        ->assertSeeHtml('id="audio-range-end" type="number" wire:model.live.debounce.500ms="rangeEndSeconds" min="0" max="86400"');
});
