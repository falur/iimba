<?php

declare(strict_types=1);

namespace App\Actions\Image;

use App\Enums\ImageGenerationFailureReason;
use App\Enums\ImageGenerationStatus;
use App\Enums\MediaFailureReason;
use App\Integrations\Contracts\MediaProvider;
use App\Models\ImageGeneration;
use Illuminate\Config\Repository as Config;
use Lorisleiva\Actions\Concerns\AsAction;
use Lorisleiva\Actions\Decorators\JobDecorator;

/**
 * Задача опроса: спрашивает статус запроса и переставляет себя с задержкой,
 * пока запрос не завершится. Первое время опрос частый, дальше редкий.
 * По истечении срока удержания опрос прекращается, и генерация переходит
 * в ошибку: дольше держать средства пользователя нельзя.
 */
final class PollImageGeneration
{
    use AsAction;

    public function __construct(
        private readonly MediaProvider $mediaProvider,
        private readonly Config $config,
        private readonly CompleteImageGeneration $completeImageGeneration,
        private readonly FailImageGeneration $failImageGeneration,
    ) {}

    public function handle(int $generationId): void
    {
        $generation = ImageGeneration::query()->find($generationId);

        if (! $generation instanceof ImageGeneration) {
            return;
        }

        if ($generation->status !== ImageGenerationStatus::Running || $generation->provider_request_id === null) {
            return;
        }

        if ($this->isHoldExpired($generation)) {
            $this->failImageGeneration->handle(
                generationId: $generation->id,
                reason: ImageGenerationFailureReason::HoldExpired,
            );

            return;
        }

        $status = $this->mediaProvider->imageRequestStatus(
            modelCode: $generation->imageModel->model_code,
            requestId: $generation->provider_request_id,
        );

        if (! $status->isKnown) {
            $this->failImageGeneration->handle(
                generationId: $generation->id,
                reason: $this->failureReason($status->failureReason),
            );

            return;
        }

        if ($status->status?->isCompleted() === true) {
            $this->completeImageGeneration->handle($generation->id);

            return;
        }

        $this->dispatchJob($generation);
    }

    /**
     * Истёк ли срок удержания под эту генерацию.
     */
    private function isHoldExpired(ImageGeneration $generation): bool
    {
        $lifetimeMinutes = $this->config->integer('billing.image_hold_lifetime_minutes');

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
    private function failureReason(?MediaFailureReason $reason): ImageGenerationFailureReason
    {
        return match ($reason) {
            MediaFailureReason::ProxyUnavailable => ImageGenerationFailureReason::ProxyUnavailable,
            MediaFailureReason::Timeout => ImageGenerationFailureReason::Timeout,
            default => ImageGenerationFailureReason::ProviderError,
        };
    }

    /**
     * Поставить следующий опрос с задержкой.
     */
    public function dispatchJob(ImageGeneration $generation): void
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
