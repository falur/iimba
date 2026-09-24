<?php

declare(strict_types=1);

use App\Actions\Audio\CompleteAudioGeneration;
use App\Actions\Audio\RunAudioGeneration;
use App\Actions\Audio\StartAudioGeneration;
use App\Data\Audio\AudioGenerationRequestData;
use App\Data\Audio\AudioPriceRuleData;
use App\Enums\AudioDurationUnit;
use App\Enums\AudioKind;
use App\Enums\AudioPriceFormula;
use App\Enums\MediaGenerationRefusalReason;
use App\Enums\MediaGenerationStatus;
use App\Livewire\Audio\Audios;
use App\Livewire\Video\Videos;
use App\Models\AudioGeneration;
use App\Models\AudioModel;
use App\Models\User;
use App\Models\VideoGeneration;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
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
 * Настоящий ролик заданной длительности.
 */
function videoSoundUpload(int $seconds = 8): UploadedFile
{
    $path = sys_get_temp_dir().'/video-sound-'.uniqid().'.mp4';

    exec(command: sprintf(
        'ffmpeg -hide_banner -loglevel error -f lavfi -i color=c=black:s=64x64:r=10 -t %d -y %s 2>&1',
        $seconds,
        escapeshellarg($path),
    ), result_code: $exitCode);

    expect($exitCode)->toBe(0);

    return new UploadedFile(path: $path, originalName: 'ролик.mp4', test: true);
}

/**
 * Ответы провайдера по звуку к ролику.
 */
function fakeVideoSoundResponses(): void
{
    Http::fake([
        'queue.fal.test/*/requests/*/status' => Http::response(['status' => 'COMPLETED']),
        'queue.fal.test/*/requests/*' => Http::response(['audio' => ['url' => 'https://storage.fal.test/sound.mp3']]),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-sound', 'status' => 'IN_QUEUE']),
        'storage.fal.test/*' => Http::response(audioBytes()),
    ]);
}

/**
 * Модель звука к видео: цена за секунду ролика, наценка 100%.
 */
function videoSoundModel(?int $durationMax = null): AudioModel
{
    return AudioModel::factory()->videoSound()->create([
        'model_code' => 'fal-ai/video-sound',
        'markup_percent' => 100,
        'provider_unit_price' => 100_000,
        'duration_max' => $durationMax,
    ]);
}

/**
 * Готовый ролик пользователя, годный источником.
 */
function readyVideoGeneration(User $user, int $seconds = 8): VideoGeneration
{
    $generation = VideoGeneration::factory()->succeeded()->for($user)->create();

    $path = sys_get_temp_dir().'/video-source-'.uniqid().'.mp4';

    exec(command: sprintf(
        'ffmpeg -hide_banner -loglevel error -f lavfi -i color=c=black:s=64x64:r=10 -t %d -y %s 2>&1',
        $seconds,
        escapeshellarg($path),
    ), result_code: $exitCode);

    expect($exitCode)->toBe(0);

    $generation->addMedia($path)->usingFileName('result.mp4')->toMediaCollection(VideoGeneration::RESULT_COLLECTION);

    return $generation->refresh();
}

/**
 * Настоящий озвученный ролик: видеодорожка и звук в одном контейнере mp4.
 * Так отвечает часть моделей звука к видео — отдельного файла звука
 * у них нет.
 */
function videoSoundResultWithVideoStream(int $seconds = 2): string
{
    $path = sys_get_temp_dir().'/video-sound-result-'.uniqid().'.mp4';

    exec(command: sprintf(
        'ffmpeg -hide_banner -loglevel error -f lavfi -i color=c=black:s=64x64:r=10 '
        .'-f lavfi -i anullsrc=r=44100:cl=mono -t %d -c:v libx264 -c:a aac -shortest -y %s 2>&1',
        $seconds,
        escapeshellarg($path),
    ), result_code: $exitCode);

    expect($exitCode)->toBe(0);

    return $path;
}

/**
 * Потоки файла в медиатеке по их виду: им проверяется, что сохранён
 * именно звук, а не ролик целиком.
 *
 * @return array<int, string>
 */
function mediaStreamKinds(Media $media): array
{
    $path = sys_get_temp_dir().'/media-streams-'.uniqid();

    file_put_contents($path, Storage::disk($media->disk)->get($media->getPathRelativeToRoot()));

    exec(command: sprintf(
        'ffprobe -v error -show_entries stream=codec_type -of default=noprint_wrappers=1:nokey=1 %s 2>&1',
        escapeshellarg($path),
    ), output: $output, result_code: $exitCode);

    unlink($path);

    expect($exitCode)->toBe(0);

    return array_values(array_filter(array_map(trim(...), $output)));
}

test('звук к ролику проходит общий поток и списывает по длительности ролика', function (): void {
    fakeVideoSoundResponses();

    $user = User::factory()->create(['balance' => 1_000_000]);

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(
            audioModelId: videoSoundModel()->id,
            prompt: 'шаги по гравию',
            sourceFile: videoSoundUpload(8),
        ),
    );

    $generation = AudioGeneration::query()->findOrFail($result->generationId);

    expect($result->isStarted)->toBeTrue()
        ->and($generation->kind)->toBe(AudioKind::VideoSound)
        ->and($generation->duration_seconds)->toBe(8)
        ->and($generation->held_amount)->toBe(16_00)
        ->and($generation->sourceAudio())->not->toBeNull();

    app(RunAudioGeneration::class)->handle($generation->id);

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && str_contains(haystack: $request->url(), needle: 'fal-ai/video-sound')
        && str_starts_with(haystack: (string) ($request->data()['video_url'] ?? ''), needle: 'data:'));

    $generation->refresh();
    $generation->status = MediaGenerationStatus::Running;
    $generation->save();

    app(CompleteAudioGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Succeeded)
        ->and($generation->charged_amount)->toBe(16_00)
        ->and($generation->hasResult())->toBeTrue();
});

test('ролик длиннее предела модели к запуску не принимается', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(
            audioModelId: videoSoundModel(durationMax: 10)->id,
            prompt: 'шаги по гравию',
            sourceFile: videoSoundUpload(12),
        ),
    );

    expect($result->isStarted)->toBeFalse()
        ->and($result->refusalReason)->toBe(MediaGenerationRefusalReason::SourceFileTooLong)
        ->and(AudioGeneration::query()->count())->toBe(0);
});

test('ролик длиннее предела модели, объявившей поле длительности, отказывает длиной файла', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $model = videoSoundModel(durationMax: 10);
    $model->duration_field = 'duration';
    $model->duration_unit = AudioDurationUnit::Seconds;
    $model->duration_min = 1;
    $model->save();

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(
            audioModelId: $model->id,
            prompt: 'шаги по гравию',
            sourceFile: videoSoundUpload(12),
        ),
    );

    expect($model->offersDuration())->toBeTrue()
        ->and($model->offersDurationChoice())->toBeFalse()
        ->and($result->isStarted)->toBeFalse()
        ->and($result->refusalReason)->toBe(MediaGenerationRefusalReason::SourceFileTooLong)
        ->and(AudioGeneration::query()->count())->toBe(0);
});

test('подсказка к ролику необязательна, а у моделей со своим умолчанием обязательна', function (bool $requiresPrompt, bool $isStarted): void {
    fakeVideoSoundResponses();

    $user = User::factory()->create(['balance' => 1_000_000]);
    $model = videoSoundModel();
    $model->requires_prompt = $requiresPrompt;
    $model->save();

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(
            audioModelId: $model->id,
            sourceFile: videoSoundUpload(),
        ),
    );

    expect($result->isStarted)->toBe($isStarted)
        ->and($model->requiresPrompt())->toBe($requiresPrompt);
})->with([
    'подсказка необязательна' => [false, true],
    'модель требует подсказку' => [true, false],
]);

test('действие «Озвучить» ведёт в раздел аудио с подставленным роликом', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $source = readyVideoGeneration($user);

    Livewire::actingAs($user)
        ->test(Videos::class)
        ->call('sendToAudio', $source->id)
        ->assertRedirect(route(name: 'audio.index', parameters: [
            'kind' => AudioKind::VideoSound->value,
            'source' => $source->id,
        ]));
});

test('незавершённый ролик на озвучку не отправляется', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $source = VideoGeneration::factory()->for($user)->create();

    Livewire::actingAs($user)
        ->test(Videos::class)
        ->call('sendToAudio', $source->id)
        ->assertHasErrors(['sourceGenerationId'])
        ->assertNoRedirect();
});

test('приход из истории видео открывает вид «Звук к видео» с роликом', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    $model = videoSoundModel();
    $source = readyVideoGeneration(user: $user, seconds: 6);

    Livewire::actingAs($user)
        ->withQueryParams(['kind' => AudioKind::VideoSound->value, 'source' => $source->id])
        ->test(Audios::class)
        ->assertSet('kind', AudioKind::VideoSound->value)
        ->assertSet('sourceGenerationId', $source->id)
        ->assertSet('audioModelId', $model->id)
        ->tap(function ($component) use ($source): void {
            expect($component->instance()->sourceMedia()?->id)->toBe($source->resultVideo()?->id)
                ->and($component->instance()->sourceDurationSeconds())->toBe(6)
                ->and($component->instance()->estimatedPrice())->toBe(12_00);
        });
});

test('форма звука к видео предлагает ролики из истории видео', function (): void {
    $user = User::factory()->create(['balance' => 1_000_000]);
    videoSoundModel();
    $video = readyVideoGeneration($user);
    $audio = AudioGeneration::factory()->succeeded()->for($user)->create();

    Livewire::actingAs($user)
        ->test(Audios::class)
        ->call('setKind', AudioKind::VideoSound->value)
        ->tap(function ($component) use ($video, $audio): void {
            $candidates = $component->instance()->sourceCandidates();

            expect($candidates->pluck('id')->all())->toBe([$video->id])
                ->and($candidates->first())->toBeInstanceOf(VideoGeneration::class)
                ->and($candidates->pluck('id')->all())->not->toContain($audio->id);
        });
});

test('озвученный ролик сохраняется отдельным файлом звука, а не видео', function (): void {
    $resultPath = videoSoundResultWithVideoStream();

    Http::fake([
        'queue.fal.test/*/requests/*/status' => Http::response(['status' => 'COMPLETED']),
        'queue.fal.test/*/requests/*' => Http::response(['audio' => ['url' => 'https://storage.fal.test/result.mp4']]),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-sound', 'status' => 'IN_QUEUE']),
        'storage.fal.test/*' => Http::response((string) file_get_contents($resultPath)),
    ]);

    $user = User::factory()->create(['balance' => 1_000_000]);

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(
            audioModelId: videoSoundModel()->id,
            prompt: 'шаги по гравию',
            sourceFile: videoSoundUpload(8),
        ),
    );

    $generation = AudioGeneration::query()->findOrFail($result->generationId);
    $generation->status = MediaGenerationStatus::Running;
    $generation->provider_request_id = 'req-sound';
    $generation->save();

    app(CompleteAudioGeneration::class)->handle($generation->id);

    $generation->refresh();
    $stored = $generation->resultAudio();

    unlink($resultPath);

    expect($generation->status)->toBe(MediaGenerationStatus::Succeeded)
        ->and($stored?->file_name)->toBe('result.mp3')
        // Карточка раздела обещает отдельный файл звука: видеодорожки
        // в сохранённом результате быть не должно.
        ->and(mediaStreamKinds($stored))->toBe(['audio']);
});

test('модель, не умеющая меньше двух вариантов, платит за оба и оставляет один файл', function (): void {
    // Провайдер отдаёт столько файлов, сколько вариантов заказано, и берёт
    // плату за каждый: пользователю уходит первый, а счёт обязан сойтись
    // с фактическим.
    Config::set('fal.storage_url', 'https://rest.fal.test');

    Http::fake([
        'rest.fal.test/*' => Http::response([
            'file_url' => 'https://cdn.fal.test/files/source.mp4',
            'upload_url' => 'https://cdn.fal.test/upload/signed-1',
        ]),
        'cdn.fal.test/upload/*' => Http::response(status: 200),
        'queue.fal.test/*/requests/*/status' => Http::response(['status' => 'COMPLETED']),
        'queue.fal.test/*/requests/*' => Http::response(['audio' => [
            ['url' => 'https://storage.fal.test/sound-1.mp3'],
            ['url' => 'https://storage.fal.test/sound-2.mp3'],
        ]]),
        'queue.fal.test/*' => Http::response(['request_id' => 'req-sound', 'status' => 'IN_QUEUE']),
        'storage.fal.test/*' => Http::response(audioBytes()),
    ]);

    $model = AudioModel::factory()->videoSound()->create([
        'model_code' => 'mirelo-ai/sfx-v1.5/video-to-audio',
        'markup_percent' => 100,
        'provider_unit_price' => 100_000,
        'duration_max' => null,
        'price_rule' => new AudioPriceRuleData(
            formula: AudioPriceFormula::PerSecond,
            expectedUnit: 'seconds',
            expectedUnitPrice: 100_000,
            billedSamples: 2,
        ),
    ]);

    $user = User::factory()->create(['balance' => 1_000_000]);

    $result = app(StartAudioGeneration::class)->handle(
        user: $user,
        request: new AudioGenerationRequestData(
            audioModelId: $model->id,
            prompt: 'шаги по гравию',
            sourceFile: videoSoundUpload(4),
        ),
    );

    $generation = AudioGeneration::query()->findOrFail($result->generationId);

    // Четыре секунды ролика по два варианта: восемь единиц вместо четырёх.
    expect($generation->duration_seconds)->toBe(4)
        ->and($generation->held_amount)->toBe(16_00);

    app(RunAudioGeneration::class)->handle($generation->id);

    // Просьба об одном варианте провайдером отклоняется: минимум у неё два.
    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && str_contains(haystack: $request->url(), needle: 'mirelo-ai/sfx-v1.5/video-to-audio')
        && data_get($request->data(), 'num_samples') === 2);

    $generation->refresh();
    $generation->status = MediaGenerationStatus::Running;
    $generation->save();

    app(CompleteAudioGeneration::class)->handle($generation->id);

    $generation->refresh();

    expect($generation->status)->toBe(MediaGenerationStatus::Succeeded)
        ->and($generation->charged_amount)->toBe(16_00)
        ->and($generation->getMedia(AudioGeneration::RESULT_COLLECTION))->toHaveCount(1);
});
