<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Enums\MediaFailureReason;
use App\Enums\MediaGenerationFailureReason;
use App\Enums\MediaGenerationKind;
use App\Enums\MediaGenerationStatus;
use App\Enums\QueueName;
use App\Integrations\Contracts\MediaProvider;
use App\Models\ImageGeneration;
use App\Support\MediaGenerationWatch;
use Illuminate\Config\Repository as Config;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Decorators\JobDecorator;

/**
 * Задача опроса: спрашивает статус запроса и переставляет себя с задержкой,
 * пока запрос не завершится. Первое время опрос частый, дальше редкий.
 * По истечении срока удержания опрос прекращается, и генерация переходит
 * в ошибку: дольше держать средства пользователя нельзя.
 *
 * Каждый следующий опрос ставится вместе с отметкой присмотра на срок этого
 * шага, а перед завершением отметка продлевается на срок самой задачи:
 * скачивание файла — самая долгая её часть.
 *
 * Оборвавшаяся связь с провайдером генерацию не завершает: до провайдера
 * не достучались, а принятый им запрос продолжает выполняться и остаётся
 * оплаченным. Такой шаг переносится следующим опросом, и предел здесь один —
 * срок жизни удержания.
 */
final class PollImageGeneration
{
    use AsAction;

    /**
     * Срок задачи: длиннее суммы таймаутов запросов внутри неё — статуса,
     * результата и скачивания файла. Секунды.
     */
    public const int JOB_TIMEOUT_SECONDS = 240;

    public function __construct(
        private readonly MediaProvider $mediaProvider,
        private readonly Config $config,
        private readonly CompleteImageGeneration $completeImageGeneration,
        private readonly FailImageGeneration $failImageGeneration,
        private readonly MediaGenerationWatch $watch,
    ) {}

    public function handle(int $generationId): void
    {
        $generation = ImageGeneration::query()->find($generationId);

        if (! $generation instanceof ImageGeneration) {
            return;
        }

        if ($generation->status !== MediaGenerationStatus::Running) {
            return;
        }

        if ($generation->provider_request_id === null) {
            $this->failImageGeneration->handle(
                generationId: $generation->id,
                reason: MediaGenerationFailureReason::ProviderError,
            );

            return;
        }

        if ($this->isHoldExpired($generation)) {
            $this->failImageGeneration->handle(
                generationId: $generation->id,
                reason: MediaGenerationFailureReason::HoldExpired,
            );

            return;
        }

        $status = $this->mediaProvider->requestStatus(
            modelCode: $generation->imageModel->model_code,
            requestId: $generation->provider_request_id,
        );

        if (! $status->isKnown) {
            if ($status->failureReason?->isConnectionFailure() === true) {
                $this->dispatchJob($generation);

                return;
            }

            $this->failImageGeneration->handle(
                generationId: $generation->id,
                reason: $this->failureReason($status->failureReason),
            );

            return;
        }

        if ($status->status?->isCompleted() === true) {
            $this->complete($generation);

            return;
        }

        $this->dispatchJob($generation);
    }

    /**
     * Забрать готовый результат, а если завершение не состоялось из-за связи
     * с провайдером — вернуть генерацию в опрос: работу провайдер уже сделал,
     * и бросать её из-за оборвавшегося шага нельзя. Генерация, оставшаяся
     * в выполнении, до результата не дошла.
     */
    private function complete(ImageGeneration $generation): void
    {
        $this->watch->mark(
            kind: MediaGenerationKind::Image,
            generationId: $generation->id,
            seconds: self::JOB_TIMEOUT_SECONDS + $this->config->integer('fal.watch.grace'),
        );

        $this->completeImageGeneration->handle($generation->id);

        if ($generation->refresh()->status === MediaGenerationStatus::Running) {
            $this->dispatchJob($generation);
        }
    }

    /**
     * Истёк ли срок удержания под эту генерацию. Спрашивается об этом
     * сначала журнал операций: удержание, уже снятое фоновым закрытием
     * просроченных, — свершившийся факт, и генерация с ним обязана
     * завершиться отказом, а не дойти до списания, которому нечего закрывать.
     * Срок из настроек остаётся вторым признаком: он срабатывает раньше,
     * чем фоновое закрытие доберётся до удержания.
     */
    private function isHoldExpired(ImageGeneration $generation): bool
    {
        if ($generation->hasReleasedHold()) {
            return true;
        }

        $lifetimeMinutes = $this->config->integer('billing.media_hold_lifetime_minutes');

        return $generation->created_at !== null
            && $generation->created_at->addMinutes($lifetimeMinutes)->isPast();
    }

    /**
     * Через сколько секунд спросить статус снова: первые минуты часто,
     * дальше реже.
     */
    private function delaySeconds(ImageGeneration $generation): int
    {
        $startedAt = $generation->started_at;
        $initialPeriodMinutes = $this->config->integer('fal.polling.initial_period_minutes');

        if ($startedAt === null || $startedAt->addMinutes($initialPeriodMinutes)->isFuture()) {
            return $this->config->integer('fal.polling.initial_interval');
        }

        return $this->config->integer('fal.polling.interval');
    }

    /**
     * Причина отказа провайдера в терминах генерации.
     */
    private function failureReason(?MediaFailureReason $reason): MediaGenerationFailureReason
    {
        return match ($reason) {
            MediaFailureReason::ProxyUnavailable => MediaGenerationFailureReason::ProxyUnavailable,
            MediaFailureReason::Timeout => MediaGenerationFailureReason::Timeout,
            MediaFailureReason::ContentRejected => MediaGenerationFailureReason::ContentRejected,
            default => MediaGenerationFailureReason::ProviderError,
        };
    }

    /**
     * Поставить следующий опрос с задержкой и присмотреть за генерацией
     * до него: не состоявшись, опрос даст отметке протухнуть, и сторож
     * поставит задачу заново.
     */
    public function dispatchJob(ImageGeneration $generation): void
    {
        $delaySeconds = $this->delaySeconds($generation);

        $this->watch->mark(
            kind: MediaGenerationKind::Image,
            generationId: $generation->id,
            seconds: $delaySeconds + $this->config->integer('fal.watch.grace'),
        );

        self::dispatch($generation->id)->delay($delaySeconds);
    }

    /**
     * Задача разбирается очередью изображений: всплеск соседнего домена
     * её воркеров не занимает. Повторных попыток у задачи нет: несостоявшийся
     * из-за связи шаг переносит сам опрос, а ответ провайдера — это исход
     * генерации, а не сбой задачи.
     */
    public function configureJob(JobDecorator $job): void
    {
        $job->onQueue(QueueName::Images->value)->setTries(1)->setTimeout(self::JOB_TIMEOUT_SECONDS);
    }

    public function asJob(int $generationId): void
    {
        $this->handle($generationId);
    }
}
