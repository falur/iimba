<?php

declare(strict_types=1);

use App\Actions\Audio\CompleteAudioGeneration;
use App\Actions\Audio\RunAudioGeneration;
use App\Actions\Audio\StartAudioGeneration;
use App\Data\Audio\AudioGenerationRequestData;
use App\Enums\AudioKind;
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
        'storage.fal.test/*' => Http::response('содержимое-звука'),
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
