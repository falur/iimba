<?php

declare(strict_types=1);

use App\Actions\Image\PollImageGeneration;
use App\Actions\Image\RunImageGeneration;
use App\Actions\Media\ResumeAbandonedMediaGenerations;
use App\Actions\Video\PollVideoGeneration;
use App\Actions\Video\RunVideoGeneration;
use App\Enums\MediaGenerationKind;
use App\Enums\MediaGenerationStatus;
use App\Models\ImageGeneration;
use App\Models\VideoGeneration;
use App\Support\MediaGenerationWatch;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Queue::fake();

    Config::set('fal.watch.abandoned_after', 60);
    Config::set('fal.watch.grace', 30);

    Http::preventStrayRequests();
});

/**
 * Генерация, созданная давно: свежая брошенной не считается.
 */
function agedImageGeneration(MediaGenerationStatus $status = MediaGenerationStatus::Queued): ImageGeneration
{
    $factory = $status === MediaGenerationStatus::Running
        ? ImageGeneration::factory()->running()
        : ImageGeneration::factory();

    $generation = $factory->create();
    $generation->created_at = now()->subMinutes(5);
    $generation->save();

    return $generation;
}

function agedVideoGeneration(MediaGenerationStatus $status = MediaGenerationStatus::Queued): VideoGeneration
{
    $factory = $status === MediaGenerationStatus::Running
        ? VideoGeneration::factory()->running()
        : VideoGeneration::factory();

    $generation = $factory->create();
    $generation->created_at = now()->subMinutes(5);
    $generation->save();

    return $generation;
}

test('генерация в очереди без отметки получает задачу запуска', function (): void {
    $image = agedImageGeneration();
    $video = agedVideoGeneration();

    expect(app(ResumeAbandonedMediaGenerations::class)->handle())->toBe(2);

    RunImageGeneration::assertPushed(
        fn (RunImageGeneration $action, array $parameters): bool => $parameters[0] === $image->id,
    );
    RunVideoGeneration::assertPushed(
        fn (RunVideoGeneration $action, array $parameters): bool => $parameters[0] === $video->id,
    );
});

test('выполняющаяся генерация без отметки получает задачу опроса', function (): void {
    $image = agedImageGeneration(MediaGenerationStatus::Running);
    $video = agedVideoGeneration(MediaGenerationStatus::Running);

    expect(app(ResumeAbandonedMediaGenerations::class)->handle())->toBe(2);

    PollImageGeneration::assertPushed(
        fn (PollImageGeneration $action, array $parameters): bool => $parameters[0] === $image->id,
    );
    PollVideoGeneration::assertPushed(
        fn (PollVideoGeneration $action, array $parameters): bool => $parameters[0] === $video->id,
    );
});

test('живая цепочка опроса оставляет отметку, и сторож генерацию не трогает', function (): void {
    $image = agedImageGeneration(MediaGenerationStatus::Running);
    $video = agedVideoGeneration(MediaGenerationStatus::Running);

    app(PollImageGeneration::class)->dispatchJob($image);
    app(PollVideoGeneration::class)->dispatchJob($video);

    Queue::fake();

    expect(app(ResumeAbandonedMediaGenerations::class)->handle())->toBe(0);

    PollImageGeneration::assertNotPushed();
    PollVideoGeneration::assertNotPushed();
});

test('протухшая отметка делает генерацию видимой сторожу', function (): void {
    $generation = agedImageGeneration(MediaGenerationStatus::Running);

    app(PollImageGeneration::class)->dispatchJob($generation);

    expect(app(ResumeAbandonedMediaGenerations::class)->handle())->toBe(0);

    $this->travelTo(now()->addSeconds(Config::integer('fal.polling.initial_interval') + Config::integer('fal.watch.grace') + 1));

    expect(app(ResumeAbandonedMediaGenerations::class)->handle())->toBe(1);
});

test('завершённые генерации сторож не трогает', function (): void {
    ImageGeneration::factory()->succeeded()->create();
    ImageGeneration::factory()->failed()->create();
    ImageGeneration::factory()->cancelled()->create();
    VideoGeneration::factory()->succeeded()->create();
    VideoGeneration::factory()->failed()->create();
    VideoGeneration::factory()->cancelled()->create();

    expect(app(ResumeAbandonedMediaGenerations::class)->handle())->toBe(0);
});

test('только что созданная генерация брошенной не считается', function (): void {
    ImageGeneration::factory()->create();
    VideoGeneration::factory()->create();

    expect(app(ResumeAbandonedMediaGenerations::class)->handle())->toBe(0);
});

test('постановка генерации в очередь оставляет отметку присмотра', function (): void {
    $image = agedImageGeneration();
    $video = agedVideoGeneration();

    app(RunImageGeneration::class)->dispatchJob($image);
    app(RunVideoGeneration::class)->dispatchJob($video);

    $watch = app(MediaGenerationWatch::class);

    expect($watch->isWatched(kind: MediaGenerationKind::Image, generationId: $image->id))->toBeTrue()
        ->and($watch->isWatched(kind: MediaGenerationKind::Video, generationId: $video->id))->toBeTrue();
});

test('задача сторожа возвращает брошенную генерацию в обработку', function (): void {
    $image = agedImageGeneration();
    $video = agedVideoGeneration(MediaGenerationStatus::Running);

    app(ResumeAbandonedMediaGenerations::class)->asJob();

    RunImageGeneration::assertPushed(
        fn (RunImageGeneration $action, array $parameters): bool => $parameters[0] === $image->id,
    );
    PollVideoGeneration::assertPushed(
        fn (PollVideoGeneration $action, array $parameters): bool => $parameters[0] === $video->id,
    );
});

test('команда сторожа показывает число возвращённых генераций', function (): void {
    agedImageGeneration();

    $this->artisan('media:resume-abandoned-generations')
        ->expectsOutputToContain('Возвращено генераций: 1.')
        ->assertSuccessful();
});

test('на здоровой очереди команда сторожа не возвращает ни одной генерации', function (): void {
    $image = agedImageGeneration(MediaGenerationStatus::Running);
    $video = agedVideoGeneration(MediaGenerationStatus::Running);

    app(PollImageGeneration::class)->dispatchJob($image);
    app(PollVideoGeneration::class)->dispatchJob($video);

    $this->artisan('media:resume-abandoned-generations')
        ->expectsOutputToContain('Возвращено генераций: 0.')
        ->assertSuccessful();
});
