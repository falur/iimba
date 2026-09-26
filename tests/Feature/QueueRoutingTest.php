<?php

declare(strict_types=1);

use App\Actions\Article\PruneArticleAttachments;
use App\Actions\Audio\SyncAudioModels;
use App\Actions\Billing\CloseExpiredHolds;
use App\Actions\Billing\ReconcileMediaCharges;
use App\Actions\Billing\ReconcilePendingPayments;
use App\Actions\Billing\ReconcilePendingRefunds;
use App\Actions\Billing\ResendUnsentRefunds;
use App\Actions\Chat\SyncChatModels;
use App\Actions\Image\PollImageGeneration;
use App\Actions\Image\RunImageGeneration;
use App\Actions\Image\SyncImageModels;
use App\Actions\Media\ResumeAbandonedMediaGenerations;
use App\Actions\Telegram\PruneBotUpdates;
use App\Actions\Video\PollVideoGeneration;
use App\Actions\Video\RunVideoGeneration;
use App\Actions\Video\SyncVideoModels;
use App\Enums\QueueName;
use App\Models\ImageGeneration;
use App\Models\VideoGeneration;
use Illuminate\Bus\UniqueLock;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Queue::fake();
});

/**
 * Событие расписания с этим именем. Имя события — сигнатура одноимённой
 * команды, поэтому событие опознаётся по нему, а не по строке команды:
 * работу событие больше не выполняет и команды в себе не держит.
 */
function scheduledEvent(string $name): Event
{
    $events = array_values(array_filter(
        array: app(Schedule::class)->events(),
        callback: static fn (Event $event): bool => $event->description === $name,
    ));

    expect($events)->toHaveCount(1);

    return $events[0];
}

/**
 * Отпустить блокировку уникальности так же, как её отпускает очередь,
 * закончив задачу.
 */
function releaseUniqueJobLock(string $action): void
{
    (new UniqueLock(app(Cache::class)))->release($action::makeJob());
}

/**
 * Все одиннадцать задач расписания: имя события, Action и очередь, в которую
 * событие обязано её поставить.
 *
 * @return array<string, array<int, mixed>>
 */
function scheduledJobs(): array
{
    return [
        'чат-модели' => ['chat-models:sync', SyncChatModels::class, QueueName::Chats],
        'модели изображений' => ['image-models:sync', SyncImageModels::class, QueueName::Images],
        'модели видео' => ['video-models:sync', SyncVideoModels::class, QueueName::Video],
        'аудио-модели' => ['audio-models:sync', SyncAudioModels::class, QueueName::Audio],
        'просроченные удержания' => ['billing:close-expired-holds', CloseExpiredHolds::class, QueueName::Default],
        'сторож генераций' => ['media:resume-abandoned-generations', ResumeAbandonedMediaGenerations::class, QueueName::Default],
        'суточная сверка' => ['billing:reconcile-media-charges', ReconcileMediaCharges::class, QueueName::Default],
        'досверка платежей' => ['payments:reconcile-pending', ReconcilePendingPayments::class, QueueName::Default],
        'досверка возвратов' => ['refunds:reconcile-pending', ReconcilePendingRefunds::class, QueueName::Default],
        'досылка возвратов' => ['refunds:resend-unsent', ResendUnsentRefunds::class, QueueName::Default],
        'уборка картинок записок' => ['articles:prune-attachments', PruneArticleAttachments::class, QueueName::Default],
        'уборка обновлений бота' => ['telegram:prune-updates', PruneBotUpdates::class, QueueName::Default],
    ];
}

test('медийная задача уходит в очередь своего домена', function (string $action, string $model, QueueName $queue): void {
    $generation = $model::factory()->create();

    app($action)->dispatchJob($generation);

    $action::assertPushedOn($queue->value);
})->with([
    'запуск изображения' => [RunImageGeneration::class, ImageGeneration::class, QueueName::Images],
    'опрос изображения' => [PollImageGeneration::class, ImageGeneration::class, QueueName::Images],
    'запуск видео' => [RunVideoGeneration::class, VideoGeneration::class, QueueName::Video],
    'опрос видео' => [PollVideoGeneration::class, VideoGeneration::class, QueueName::Video],
]);

test('каждую очередь разбирает ровно один супервизор Horizon', function (): void {
    $served = [];

    foreach (Config::array('horizon.defaults') as $supervisor) {
        foreach ($supervisor['queue'] as $queue) {
            $served[] = $queue;
        }
    }

    $declared = array_map(static fn (QueueName $queue): string => $queue->value, QueueName::cases());

    sort($served);
    sort($declared);

    expect($served)->toBe($declared);
});

test('у каждой очереди задан порог ожидания', function (): void {
    $waits = Config::array('horizon.waits');

    foreach (QueueName::cases() as $queue) {
        expect($waits)->toHaveKey('redis:'.$queue->value);
    }
});

test('событие расписания ставит задачу в назначенную ей очередь', function (string $name, string $action, QueueName $queue): void {
    scheduledEvent($name)->run(app());

    $action::assertPushedOn($queue->value);
})->with(scheduledJobs());

test('задача расписания не копит дубликаты, пока прежняя не разобрана', function (string $name, string $action): void {
    $event = scheduledEvent($name);

    $event->run(app());
    $event->run(app());

    $action::assertPushed(1);

    releaseUniqueJobLock($action);
    $event->run(app());

    $action::assertPushed(2);
})->with(scheduledJobs());

test('блокировка уникальности задачи расписания переживает саму задачу', function (string $name, string $action): void {
    expect($action::JOB_UNIQUE_FOR_SECONDS)->toBeGreaterThan($action::JOB_TIMEOUT_SECONDS);
})->with(scheduledJobs());

test('задача синхронизации медиа-каталога живёт дольше суммы своих запросов к провайдеру', function (string $action, string $models): void {
    $batches = (int) ceil(count(Config::array($models)) / Config::integer('fal.catalog_batch_size'));

    // За каждую порцию кодов провайдер спрашивается дважды: метаданные и цены.
    $requests = $batches * 2 * Config::integer('fal.timeouts.catalog');

    expect($action::JOB_TIMEOUT_SECONDS)->toBeGreaterThan($requests);
})->with([
    'модели изображений' => [SyncImageModels::class, 'fal.image_models'],
    'модели видео' => [SyncVideoModels::class, 'fal.video_models'],
    'аудио-модели' => [SyncAudioModels::class, 'fal.audio_models'],
]);

test('задача синхронизации каталога чатов живёт дольше своего запроса к провайдеру', function (): void {
    expect(SyncChatModels::JOB_TIMEOUT_SECONDS)->toBeGreaterThan(Config::integer('openrouter.timeouts.catalog'));
});

test('задача суточной сверки живёт дольше запроса счёта у провайдера', function (): void {
    expect(ReconcileMediaCharges::JOB_TIMEOUT_SECONDS)->toBeGreaterThan(Config::integer('fal.timeouts.billing'));
});
