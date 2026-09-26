<?php

declare(strict_types=1);

use App\Actions\Image\PollImageGeneration;
use App\Actions\Image\RunImageGeneration;
use App\Actions\Video\PollVideoGeneration;
use App\Actions\Video\RunVideoGeneration;
use App\Data\System\QueueJobTimingData;
use App\Support\QueueJobTimings;
use Illuminate\Support\Facades\Config;
use Lorisleiva\Actions\Decorators\JobDecorator;

/**
 * Срок задачи очереди, заданный её собственной настройкой.
 */
function jobTimeoutOf(string $action): int
{
    $job = new JobDecorator($action, 1);

    return $job->timeout ?? 0;
}

test('задача опроса живёт дольше суммы таймаутов своих запросов', function (string $action): void {
    $requests = Config::integer('fal.timeouts.status') * 2 + Config::integer('fal.timeouts.download');

    expect(jobTimeoutOf($action))->toBeGreaterThan($requests);
})->with([
    'изображения' => PollImageGeneration::class,
    'видео' => PollVideoGeneration::class,
]);

test('задача запуска живёт дольше таймаута постановки в очередь', function (string $action): void {
    expect(jobTimeoutOf($action))->toBeGreaterThan(Config::integer('fal.timeouts.submit'));
})->with([
    'изображения' => RunImageGeneration::class,
    'видео' => RunVideoGeneration::class,
]);

test('очередь возвращает задачу в работу позже, чем истекает срок самой долгой задачи', function (): void {
    // Перечень задач берётся из каталога действий: набранный руками, он пропустил
    // бы следующую добавленную задачу молча — ровно так самая долгая задача
    // приложения однажды и осталась вне сверки.
    $timeouts = array_map(
        callback: static fn (QueueJobTimingData $job): int => $job->timeoutSeconds ?? 0,
        array: app(QueueJobTimings::class)->all(),
    );

    expect($timeouts)->not->toBeEmpty()
        ->and(Config::integer('queue.connections.redis.retry_after'))->toBeGreaterThan(max($timeouts));
});
