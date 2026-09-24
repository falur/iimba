<?php

declare(strict_types=1);

use App\Actions\Audio\RunAudioGeneration;
use App\Actions\Audio\StartAudioGeneration;
use App\Data\Audio\AudioGenerationRequestData;
use App\Data\Audio\AudioPriceRuleData;
use App\Enums\AudioDurationUnit;
use App\Enums\AudioKind;
use App\Enums\AudioOperation;
use App\Enums\AudioPriceFormula;
use App\Enums\MediaGenerationRefusalReason;
use App\Enums\MediaGenerationStatus;
use App\Livewire\Audio\Audios;
use App\Models\AudioGeneration;
use App\Models\AudioModel;
use App\Models\BalanceOperation;
use App\Models\User;
use App\Models\VideoGeneration;
use App\Support\Money;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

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
 * Настоящий медиафайл заданной длительности: его разбирает тот же `ffprobe`,
 * которым приложение читает длительность исходного файла, поэтому содержимым
 * его не подделать.
 */
function sourceMediaFile(int $seconds = 30, string $extension = 'mp3'): string
{
    $path = sys_get_temp_dir().'/audio-source-'.uniqid().'.'.$extension;

    $command = $extension === 'mp4'
        ? 'ffmpeg -hide_banner -loglevel error -f lavfi -i color=c=black:s=64x64:r=10 -t %d -y %s 2>&1'
        : 'ffmpeg -hide_banner -loglevel error -f lavfi -i anullsrc=r=44100:cl=mono -t %d -y %s 2>&1';

    exec(command: sprintf($command, $seconds, escapeshellarg($path)), result_code: $exitCode);

    expect($exitCode)->toBe(0);

    return $path;
}

/**
 * Загруженный пользователем исходный файл.
 */
function sourceUpload(int $seconds = 30, string $extension = 'mp3'): UploadedFile
{
    return new UploadedFile(
        path: sourceMediaFile(seconds: $seconds, extension: $extension),
        originalName: 'исходник.'.$extension,
        test: true,
    );
}

/**
 * Модель изменения аудио: цена за секунду исходной записи, наценка 100%.
 */
function audioEditModel(AudioOperation $operation = AudioOperation::Rework): AudioModel
{
    return AudioModel::factory()->audioEdit($operation)->create([
        'markup_percent' => 100,
        'provider_unit_price' => 100_000,
    ]);
}

/**
 * Готовая генерация аудио с файлом результата: её можно взять источником.
 */
function finishedAudioGeneration(User $user, int $seconds = 30): AudioGeneration
{
    $generation = AudioGeneration::factory()->succeeded()->for($user)->create();

    $generation->addMedia(sourceMediaFile($seconds))
        ->usingFileName('result.mp3')
        ->toMediaCollection(AudioGeneration::RESULT_COLLECTION);

    return $generation->refresh();
}

/**
 * Готовая генерация видео с роликом результата.
 */
function finishedVideoGeneration(User $user, int $seconds = 8): VideoGeneration
{
    $generation = VideoGeneration::factory()->succeeded()->for($user)->create();

    $generation->addMedia(sourceMediaFile(seconds: $seconds, extension: 'mp4'))
        ->usingFileName('result.mp4')
        ->toMediaCollection(VideoGeneration::RESULT_COLLECTION);

    return $generation->refresh();
}

test('загруженная запись даёт цену по своей длительности и хранится с генерацией', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $model = audioEditModel();

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(
            audioModelId: $model->id,
            prompt: 'сделай трек спокойнее',
            sourceFile: sourceUpload(30),
        ),
    );

    $generation = AudioGeneration::query()->findOrFail($result->generationId);

    expect($result->isStarted)->toBeTrue()
        ->and($generation->duration_seconds)->toBe(30)
        ->and($generation->source_generation_id)->toBeNull()
        ->and($generation->sourceAudio())->not->toBeNull()
        ->and($generation->held_amount)->toBe(60_00);
});

test('исходным файлом служит своя готовая генерация, и он копируется в новую', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $source = finishedAudioGeneration(user: $user, seconds: 20);

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(
            audioModelId: audioEditModel()->id,
            prompt: 'почисти запись',
            sourceGenerationId: $source->id,
        ),
    );

    $generation = AudioGeneration::query()->findOrFail($result->generationId);
    $copied = $generation->sourceAudio();

    expect($result->isStarted)->toBeTrue()
        ->and($generation->source_generation_id)->toBe($source->id)
        ->and($generation->duration_seconds)->toBe(20)
        ->and($generation->held_amount)->toBe(40_00)
        ->and($copied)->not->toBeNull()
        ->and($copied?->id)->not->toBe($source->resultAudio()?->id)
        // Копия называется исходным файлом этой генерации, а не результатом той,
        // из которой она взята: имя `result.mp3` говорило бы о файле не то.
        ->and($copied?->file_name)->toBe('source.mp3')
        ->and($source->resultAudio()?->file_name)->toBe('result.mp3');
});

test('удаление исходной генерации новую генерацию не ломает', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $source = finishedAudioGeneration($user);

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(
            audioModelId: audioEditModel()->id,
            prompt: 'сделай трек спокойнее',
            sourceGenerationId: $source->id,
        ),
    );

    $generation = AudioGeneration::query()->findOrFail($result->generationId);
    $source->resultAudio()?->delete();

    expect($generation->refresh()->sourceAudio())->not->toBeNull();
});

test('чужая и незавершённая генерация источником не принимаются', function (string $owner, string $state): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $sourceOwner = $owner === 'своя' ? $user : User::factory()->create();

    $source = $state === 'готовая'
        ? finishedAudioGeneration($sourceOwner)
        : AudioGeneration::factory()->for($sourceOwner)->create();

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(
            audioModelId: audioEditModel()->id,
            prompt: 'сделай трек спокойнее',
            sourceGenerationId: $source->id,
        ),
    );

    expect($result->isStarted)->toBeFalse()
        ->and($result->refusalReason)->toBe(MediaGenerationRefusalReason::SourceFileMissing)
        ->and(AudioGeneration::query()->where('kind', AudioKind::AudioEdit)->count())->toBe(0);
})->with([
    'чужая готовая' => ['чужая', 'готовая'],
    'своя незавершённая' => ['своя', 'в очереди'],
]);

test('модель, принимающая ролик, берёт его из истории видео', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $model = AudioModel::factory()->videoSound()->create([
        'markup_percent' => 100,
        'provider_unit_price' => 100_000,
        'duration_max' => null,
    ]);
    $source = finishedVideoGeneration(user: $user, seconds: 8);

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(
            audioModelId: $model->id,
            prompt: 'шаги по гравию',
            sourceGenerationId: $source->id,
        ),
    );

    $generation = AudioGeneration::query()->findOrFail($result->generationId);

    expect($result->isStarted)->toBeTrue()
        ->and($generation->duration_seconds)->toBe(8)
        ->and($generation->sourceAudio())->not->toBeNull();
});

test('генерация аудио роликовой модели источником не служит', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $model = AudioModel::factory()->videoSound()->create();
    $source = finishedAudioGeneration($user);

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(
            audioModelId: $model->id,
            prompt: 'шаги по гравию',
            sourceGenerationId: $source->id,
        ),
    );

    expect($result->isStarted)->toBeFalse()
        ->and($result->refusalReason)->toBe(MediaGenerationRefusalReason::SourceFileMissing);
});

test('нечитаемый исходный файл не создаёт ни генерации, ни удержания', function (AudioPriceFormula $formula): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $unit = $formula === AudioPriceFormula::PerGeneration ? 'audios' : 'seconds';
    $model = AudioModel::factory()->audioEdit()->create([
        'markup_percent' => 100,
        'price_rule' => new AudioPriceRuleData(
            formula: $formula,
            expectedUnit: $unit,
            expectedUnitPrice: 100_000,
        ),
        'provider_billing_unit' => $unit,
        'provider_unit_price' => 100_000,
    ]);

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(
            audioModelId: $model->id,
            prompt: 'сделай трек спокойнее',
            sourceFile: UploadedFile::fake()->createWithContent(name: 'запись.mp3', content: 'не запись'),
        ),
    );

    expect($result->isStarted)->toBeFalse()
        ->and($result->refusalReason)->toBe(MediaGenerationRefusalReason::SourceAudioUnreadable)
        ->and(AudioGeneration::query()->count())->toBe(0)
        ->and(BalanceOperation::query()->count())->toBe(0)
        ->and($user->refresh()->balance)->toBe(1_000_000);
})->with([
    'цена за секунду' => [AudioPriceFormula::PerSecond],
    'цена за генерацию' => [AudioPriceFormula::PerGeneration],
]);

test('исходный файл длиннее предела модели к запуску не принимается', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $model = AudioModel::factory()->videoSound()->create([
        'markup_percent' => 100,
        'provider_unit_price' => 100_000,
    ]);

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(
            audioModelId: $model->id,
            prompt: 'шаги по гравию',
            sourceFile: sourceUpload(seconds: 12, extension: 'mp4'),
        ),
    );

    expect($result->isStarted)->toBeFalse()
        ->and($result->refusalReason)->toBe(MediaGenerationRefusalReason::SourceFileTooLong)
        ->and($model->duration_max)->toBe(10)
        ->and(AudioGeneration::query()->count())->toBe(0)
        ->and(BalanceOperation::query()->count())->toBe(0);
});

test('нечитаемый образец голоса не создаёт ни генерации, ни удержания', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $model = AudioModel::factory()->speechFromSample()->create([
        'markup_percent' => 100,
        'provider_unit_price' => 1_000_000,
    ]);

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(
            audioModelId: $model->id,
            prompt: 'прочитай это моим голосом',
            sourceFile: UploadedFile::fake()->createWithContent(name: 'образец.mp3', content: 'не запись'),
        ),
    );

    expect($result->isStarted)->toBeFalse()
        ->and($result->refusalReason)->toBe(MediaGenerationRefusalReason::SourceAudioUnreadable)
        ->and(AudioGeneration::query()->count())->toBe(0)
        ->and(BalanceOperation::query()->count())->toBe(0)
        ->and($user->refresh()->balance)->toBe(1_000_000);
});

test('образец голоса длиннее предела модели к запуску не принимается', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $model = AudioModel::factory()->speechFromSample()->create([
        'markup_percent' => 100,
        'provider_unit_price' => 1_000_000,
        'duration_max' => 10,
    ]);

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(
            audioModelId: $model->id,
            prompt: 'прочитай это моим голосом',
            sourceFile: sourceUpload(seconds: 12),
        ),
    );

    expect($result->isStarted)->toBeFalse()
        ->and($result->refusalReason)->toBe(MediaGenerationRefusalReason::SourceFileTooLong)
        ->and($model->offersDuration())->toBeFalse()
        ->and(AudioGeneration::query()->count())->toBe(0)
        ->and(BalanceOperation::query()->count())->toBe(0);
});

test('годный образец голоса даёт цену по длине текста и показывает свою длительность', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $model = AudioModel::factory()->speechFromSample()->create([
        'markup_percent' => 100,
        'provider_unit_price' => 1_000_000,
        'sort_order' => 0,
    ]);

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(
            audioModelId: $model->id,
            prompt: str_repeat('а', 1000),
            sourceFile: sourceUpload(seconds: 12),
        ),
    );

    $generation = AudioGeneration::query()->findOrFail($result->generationId);

    expect($result->isStarted)->toBeTrue()
        ->and($generation->duration_seconds)->toBe(12)
        ->and($generation->held_amount)->toBe(20_00);
});

test('перезагрузка с выбранным источником оставляет свой вид, а не «Звук к видео»', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $model = audioEditModel();
    $source = finishedAudioGeneration(user: $user, seconds: 20);

    // Нумерация таблиц независима, поэтому у пользователя бывает готовый
    // ролик с тем же номером: уход в чужой вид подставил бы его.
    $video = VideoGeneration::factory()->succeeded()->for($user)->create(['id' => $source->id]);
    $video->addMedia(sourceMediaFile(seconds: 8, extension: 'mp4'))
        ->usingFileName('result.mp4')
        ->toMediaCollection(VideoGeneration::RESULT_COLLECTION);

    Livewire::actingAs($user)
        ->withQueryParams(['kind' => AudioKind::AudioEdit->value, 'source' => $source->id])
        ->test(Audios::class)
        ->assertSet('kind', AudioKind::AudioEdit->value)
        ->assertSet('audioModelId', $model->id)
        ->tap(function ($component) use ($source): void {
            expect($component->instance()->sourceMedia()?->id)->toBe($source->resultAudio()?->id);
        });
});

test('неизвестный вид в адресе равносилен виду по умолчанию', function (): void {
    Livewire::actingAs(User::factory()->create(['balance' => 1_000_000]))
        ->withQueryParams(['kind' => 'несуществующий'])
        ->test(Audios::class)
        ->assertSet('kind', AudioKind::Speech->value);
});

test('форма предлагает готовые файлы своей истории и считает по ним цену', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $model = audioEditModel();
    $source = finishedAudioGeneration(user: $user, seconds: 20);
    $foreign = finishedAudioGeneration(User::factory()->create());

    Livewire::actingAs($user)
        ->test(Audios::class)
        ->call('setKind', $model->kind->value)
        ->assertSet('audioModelId', $model->id)
        ->call('selectSource', $source->id)
        ->assertSet('sourceGenerationId', $source->id)
        ->assertSet('sourceFile', null)
        ->tap(function ($component) use ($source, $foreign): void {
            expect($component->instance()->sourceCandidates()->pluck('id')->all())->toBe([$source->id])
                ->and($component->instance()->sourceCandidates()->pluck('id')->all())->not->toContain($foreign->id)
                ->and($component->instance()->sourceDurationSeconds())->toBe(20)
                ->and($component->instance()->estimatedPrice())->toBe(40_00);
        });
});

test('расшифровки не вытесняют годные записи из выбора источника', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $model = audioEditModel();
    $source = finishedAudioGeneration(user: $user, seconds: 20);

    AudioGeneration::factory()->transcription()->succeeded()->for($user)->count(30)->create();

    Livewire::actingAs($user)
        ->test(Audios::class)
        ->call('setKind', $model->kind->value)
        ->tap(function ($component) use ($source): void {
            expect($component->instance()->sourceCandidates()->pluck('id')->all())->toBe([$source->id]);
        });
});

test('форма принимает запись у модели с записью и ролик у модели с роликом', function (string $state, string $badExtension): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $model = AudioModel::factory()->{$state}()->create(['duration_max' => null]);

    Livewire::actingAs($user)
        ->test(Audios::class)
        ->call('setKind', $model->kind->value)
        ->set('prompt', 'подсказка')
        ->set('sourceFile', UploadedFile::fake()->create(name: 'файл.'.$badExtension, kilobytes: 10))
        ->call('startGeneration')
        ->assertHasErrors(['sourceFile']);

    expect(AudioGeneration::query()->count())->toBe(0);
})->with([
    'изменение аудио не берёт ролик' => ['audioEdit', 'mp4'],
    'звук к видео не берёт запись' => ['videoSound', 'mp3'],
]);

test('форма не запускает генерацию без исходного файла', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $model = audioEditModel();

    Livewire::actingAs($user)
        ->test(Audios::class)
        ->call('setKind', $model->kind->value)
        ->set('prompt', 'сделай трек спокойнее')
        ->call('startGeneration')
        ->assertHasErrors(['sourceFile']);

    expect(AudioGeneration::query()->where('status', MediaGenerationStatus::Queued)->count())->toBe(0);
});

test('выбранный из истории файл читается один раз на все запросы формы', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $model = audioEditModel();
    $otherModel = audioEditModel();
    $source = finishedAudioGeneration(user: $user, seconds: 20);

    $component = Livewire::actingAs($user)
        ->test(Audios::class)
        ->call('setKind', $model->kind->value);

    Process::fake(['*ffprobe*' => Process::result('20.0')]);

    $component->call('selectSource', $source->id)
        ->set('prompt', 'с')
        // Перебор моделей одной операции — обычное дело: у каждой своя цена,
        // а файл при этом не меняется, и перечитывать его незачем.
        ->call('selectModel', $otherModel->id)
        ->assertSet('sourceGenerationId', $source->id)
        ->set('prompt', 'сд');

    expect($component->instance()->sourceDurationSeconds())->toBe(20);

    // Выбор источника живёт в адресе и переживает запросы, а каждое чтение —
    // выкачивание файла из объектного хранилища и запуск подпроцесса. Опрос
    // страницы, набор текста и смена модели повторять его не должны.
    Process::assertRanTimes(
        callback: static fn (PendingProcess $process): bool => is_array($process->command) && $process->command[0] === 'ffprobe',
        times: 1,
    );
});

test('заказанная длительность не доходит до генерации на исходном файле', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    // Схема провайдера поле длительности у такой модели объявляет, но в цену
    // и в запрос идёт длительность самого файла.
    $model = audioEditModel();
    $model->duration_field = 'seconds_total';
    $model->duration_unit = AudioDurationUnit::Seconds;
    $model->duration_min = 1;
    $model->duration_max = 380;
    $model->save();

    $source = finishedAudioGeneration(user: $user, seconds: 20);

    Livewire::actingAs($user)
        ->test(Audios::class)
        ->call('setKind', $model->kind->value)
        ->assertSet('audioModelId', $model->id)
        ->call('selectSource', $source->id)
        ->set('prompt', 'сделай трек спокойнее')
        ->set('durationSeconds', 300)
        ->call('startGeneration')
        ->assertHasNoErrors();

    $started = AudioGeneration::query()->where(column: 'audio_model_id', operator: '=', value: $model->id)->firstOrFail();

    expect($started->duration_seconds)->toBe(20);
});

test('исходный файл модели, не берущей содержимое, уходит провайдеру ссылкой на его хранилище', function (): void {
    Config::set('fal.storage_url', 'https://rest.fal.test');
    Config::set('fal.audio_models', [
        'fal-ai/upload-test' => [
            'kind' => 'audio_edit',
            'operation' => 'rework',
            'formula' => 'per_second',
            'expected_unit' => 'seconds',
            'expected_price' => '0.01',
            'uploads_source_file' => true,
        ],
    ]);

    Http::fake([
        'rest.fal.test/*' => Http::response([
            'file_url' => 'https://cdn.fal.test/files/source.mp3',
            'upload_url' => 'https://cdn.fal.test/upload/signed-1',
        ]),
        'cdn.fal.test/upload/*' => Http::response(status: 200),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-upload', 'status' => 'IN_QUEUE']),
    ]);

    $user = User::factory()->create(['balance' => 1_000_000]);
    $model = audioEditModel();
    $model->model_code = 'fal-ai/upload-test';
    $model->save();

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(
            audioModelId: $model->id,
            prompt: 'сделай трек спокойнее',
            sourceFile: sourceUpload(10),
        ),
    );

    app(RunAudioGeneration::class)->handle((int) $result->generationId);

    Http::assertSent(fn (Request $request): bool => str_contains(haystack: $request->url(), needle: 'queue.fal.test')
        && $request[$model->source_file_field?->value] === 'https://cdn.fal.test/files/source.mp3');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://cdn.fal.test/upload/signed-1'
        && $request->method() === 'PUT');
});

test('файл длиннее предела модели объясняется одной фразой и цены рядом не показывает', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $model = AudioModel::factory()->videoSound()->create([
        'duration_max' => 10,
        'markup_percent' => 100,
        'provider_unit_price' => 100_000,
    ]);

    $component = Livewire::actingAs($user)
        ->test(Audios::class)
        ->call('setKind', $model->kind->value)
        ->set('prompt', 'подсказка')
        ->set('sourceFile', UploadedFile::fake()->createWithContent(
            name: 'ролик.mp4',
            content: (string) file_get_contents(sourceMediaFile(seconds: 12, extension: 'mp4')),
        ))
        ->call('startGeneration');

    $component->assertHasNoErrors('sourceFile');

    expect($component->instance()->isSourceTooLong())->toBeTrue()
        ->and($component->instance()->estimatedPrice())->toBeNull()
        ->and(substr_count(haystack: $component->html(), needle: 'Файл длиннее, чем принимает модель'))->toBe(1)
        ->and(AudioGeneration::query()->count())->toBe(0);
});

test('прочитанный файл негодного типа цены рядом с отказом не показывает', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $model = audioEditModel();

    $component = Livewire::actingAs($user)
        ->test(Audios::class)
        ->call('setKind', $model->kind->value)
        ->set('prompt', 'сделай трек спокойнее')
        ->set('sourceFile', UploadedFile::fake()->createWithContent(
            name: 'ролик.mp4',
            content: (string) file_get_contents(sourceMediaFile(seconds: 8, extension: 'mp4')),
        ))
        ->call('startGeneration');

    $component->assertHasErrors(['sourceFile' => 'mimes']);

    expect($component->instance()->sourceDurationSeconds())->toBe(8)
        ->and($component->instance()->estimatedPrice())->toBeNull()
        ->and($component->html())->not->toContain(Money::format(8 * 100 * 2))
        ->and(AudioGeneration::query()->count())->toBe(0);
});

test('нечитаемый файл объясняется одной фразой и цены рядом не показывает', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $model = audioEditModel();

    $component = Livewire::actingAs($user)
        ->test(Audios::class)
        ->call('setKind', $model->kind->value)
        ->set('prompt', 'сделай трек спокойнее')
        ->set('sourceFile', UploadedFile::fake()->createWithContent(name: 'запись.mp3', content: 'не запись'))
        ->call('startGeneration');

    $component->assertHasNoErrors('sourceFile');

    expect($component->instance()->isSourceUnreadable())->toBeTrue()
        ->and($component->instance()->estimatedPrice())->toBeNull()
        ->and(substr_count(haystack: $component->html(), needle: 'Файл не прочитан'))->toBe(0)
        ->and(AudioGeneration::query()->count())->toBe(0);
});
