<?php

declare(strict_types=1);

namespace App\Actions\Video;

use App\Enums\MediaFailureReason;
use App\Enums\MediaGenerationFailureReason;
use App\Enums\MediaGenerationStatus;
use App\Integrations\Contracts\MediaProvider;
use App\Models\VideoGeneration;
use Illuminate\Config\Repository as Config;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Decorators\JobDecorator;

/**
 * Задача опроса: спрашивает статус запроса и переставляет себя с задержкой,
 * пока запрос не завершится. Первое время опрос частый, дальше редкий.
 * По истечении срока удержания опрос прекращается, и генерация переходит
 * в ошибку: дольше держать средства пользователя нельзя.
 */
final class PollVideoGeneration
{
    use AsAction;

    public function __construct(
        private readonly MediaProvider $mediaProvider,
        private readonly Config $config,
        private readonly CompleteVideoGeneration $completeVideoGeneration,
        private readonly FailVideoGeneration $failVideoGeneration,
    ) {}

    public function handle(int $generationId): void
    {
        $generation = VideoGeneration::query()->find($generationId);

        if (! $generation instanceof VideoGeneration) {
            return;
        }

        if ($generation->status !== MediaGenerationStatus::Running || $generation->provider_request_id === null) {
            return;
        }

        if ($this->isHoldExpired($generation)) {
            $this->failVideoGeneration->handle(
                generationId: $generation->id,
                reason: MediaGenerationFailureReason::HoldExpired,
            );

            return;
        }

        $status = $this->mediaProvider->requestStatus(
            modelCode: $generation->videoModel->model_code,
            requestId: $generation->provider_request_id,
        );

        if (! $status->isKnown) {
            $this->failVideoGeneration->handle(
                generationId: $generation->id,
                reason: $this->failureReason($status->failureReason),
            );

            return;
        }

        if ($status->status?->isCompleted() === true) {
            $this->completeVideoGeneration->handle($generation->id);

            return;
        }

        $this->dispatchJob($generation);
    }

    /**
     * Истёк ли срок удержания под эту генерацию.
     */
    private function isHoldExpired(VideoGeneration $generation): bool
    {
        $lifetimeMinutes = $this->config->integer('billing.media_hold_lifetime_minutes');

        return $generation->created_at !== null
            && $generation->created_at->addMinutes($lifetimeMinutes)->isPast();
    }

    /**
     * Через сколько секунд спросить статус снова: первые минуты часто,
     * дальше реже.
     */
    private function delaySeconds(VideoGeneration $generation): int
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
            default => MediaGenerationFailureReason::ProviderError,
        };
    }

    /**
     * Поставить следующий опрос с задержкой.
     */
    public function dispatchJob(VideoGeneration $generation): void
    {
        self::dispatch($generation->id)->delay($this->delaySeconds($generation));
    }

    /**
     * Повторных попыток нет: неудачный опрос — это исход генерации,
     * а не сбой задачи.
     */
    public function configureJob(JobDecorator $job): void
    {
        $job->setTries(1)->setTimeout(60);
    }

    public function asJob(int $generationId): void
    {
        $this->handle($generationId);
    }
}
