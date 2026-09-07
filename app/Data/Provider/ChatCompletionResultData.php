<?php

declare(strict_types=1);

namespace App\Data\Provider;

use App\Enums\ChatCompletionFailureReason;
use App\Enums\ChatMessageStatus;
use Spatie\LaravelData\Data;

/**
 * Итог потокового дополнения. При остановке и сбое в результате остаётся текст,
 * успевший прийти до обрыва, а расход токенов и себестоимость заполнены только
 * если провайдер успел их прислать. Себестоимость приходит в тысячных долях
 * копейки: провайдер отдаёт её вместе с ответом, и приложение её не считает.
 */
final class ChatCompletionResultData extends Data
{
    public function __construct(
        public ChatMessageStatus $status,
        public string $content,
        public ?int $promptTokens = null,
        public ?int $completionTokens = null,
        public ?int $providerCostThousandths = null,
        public ?string $providerGenerationId = null,
        public ?ChatCompletionFailureReason $failureReason = null,
    ) {}

    public static function completed(
        string $content,
        ?int $promptTokens,
        ?int $completionTokens,
        ?int $providerCostThousandths,
        ?string $providerGenerationId,
    ): self {
        return new self(
            status: ChatMessageStatus::Completed,
            content: $content,
            promptTokens: $promptTokens,
            completionTokens: $completionTokens,
            providerCostThousandths: $providerCostThousandths,
            providerGenerationId: $providerGenerationId,
        );
    }

    public static function stopped(
        string $content,
        ?int $promptTokens,
        ?int $completionTokens,
        ?int $providerCostThousandths,
        ?string $providerGenerationId,
    ): self {
        return new self(
            status: ChatMessageStatus::Stopped,
            content: $content,
            promptTokens: $promptTokens,
            completionTokens: $completionTokens,
            providerCostThousandths: $providerCostThousandths,
            providerGenerationId: $providerGenerationId,
        );
    }

    public static function failed(
        ChatCompletionFailureReason $failureReason,
        string $content = '',
        ?string $providerGenerationId = null,
    ): self {
        return new self(
            status: ChatMessageStatus::Failed,
            content: $content,
            promptTokens: null,
            completionTokens: null,
            providerCostThousandths: null,
            providerGenerationId: $providerGenerationId,
            failureReason: $failureReason,
        );
    }
}
