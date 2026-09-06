<?php

declare(strict_types=1);

namespace App\Integrations\OpenRouter;

use App\Data\Provider\ChatCompletionChunkData;
use App\Data\Provider\ChatCompletionResultData;
use App\Enums\ChatCompletionFailureReason;
use Closure;
use Psr\Http\Message\StreamInterface;
use Psr\Log\LoggerInterface;

/**
 * Сборка результата потокового дополнения. Каждый текстовый фрагмент сразу
 * уходит обработчику, статистика токенов приходит последним событием,
 * а ошибка внутри уже начавшегося потока приходит событием при успешном
 * коде ответа — и завершает ответ сбоем с уже накопленным текстом.
 */
final class OpenRouterCompletionStreamReader
{
    public function __construct(
        private readonly ServerSentEventStream $eventStream,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * @param  Closure(ChatCompletionChunkData): bool  $onChunk  возвращённый `false` останавливает генерацию
     */
    public function read(StreamInterface $body, Closure $onChunk): ChatCompletionResultData
    {
        $content = '';
        $promptTokens = null;
        $completionTokens = null;
        $generationId = null;

        try {
            foreach ($this->eventStream->events($body) as $event) {
                $payload = json_decode(json: $event, associative: true);

                if (! is_array($payload)) {
                    continue;
                }

                $generationId ??= $this->stringOf(payload: $payload, key: 'id');

                if ($this->hasError($payload)) {
                    $this->logger->error(message: 'OpenRouter прервал начавшийся поток ошибкой.', context: [
                        'reason' => ChatCompletionFailureReason::StreamError->value,
                        'code' => $this->errorCodeOf($payload),
                    ]);

                    return ChatCompletionResultData::failed(
                        failureReason: ChatCompletionFailureReason::StreamError,
                        content: $content,
                        providerGenerationId: $generationId,
                    );
                }

                $usage = $payload['usage'] ?? null;

                if (is_array($usage)) {
                    $promptTokens = $this->intOf(payload: $usage, key: 'prompt_tokens') ?? $promptTokens;
                    $completionTokens = $this->intOf(payload: $usage, key: 'completion_tokens') ?? $completionTokens;
                }

                $text = $this->deltaTextOf($payload);

                if ($text === '') {
                    continue;
                }

                $content .= $text;

                if ($onChunk(new ChatCompletionChunkData($text)) === false) {
                    return ChatCompletionResultData::stopped(
                        content: $content,
                        promptTokens: $promptTokens,
                        completionTokens: $completionTokens,
                        providerGenerationId: $generationId,
                    );
                }
            }
        } catch (ChatStreamInterruptedException $exception) {
            $reason = $exception->isTimeout
                ? ChatCompletionFailureReason::Timeout
                : ChatCompletionFailureReason::StreamError;

            $this->logger->error(message: 'Чтение потока OpenRouter оборвалось.', context: [
                'reason' => $reason->value,
            ]);

            return ChatCompletionResultData::failed(failureReason: $reason, content: $content, providerGenerationId: $generationId);
        }

        return ChatCompletionResultData::completed(
            content: $content,
            promptTokens: $promptTokens,
            completionTokens: $completionTokens,
            providerGenerationId: $generationId,
        );
    }

    /**
     * Текст очередного фрагмента. Служебные события фрагмента не несут.
     *
     * @param  array<array-key, mixed>  $payload
     */
    private function deltaTextOf(array $payload): string
    {
        $choices = $payload['choices'] ?? null;

        if (! is_array($choices)) {
            return '';
        }

        $choice = $choices[0] ?? null;

        if (! is_array($choice)) {
            return '';
        }

        $delta = $choice['delta'] ?? null;

        if (! is_array($delta)) {
            return '';
        }

        $text = $delta['content'] ?? null;

        return is_string($text) ? $text : '';
    }

    /**
     * @param  array<array-key, mixed>  $payload
     */
    private function hasError(array $payload): bool
    {
        return ($payload['error'] ?? null) !== null;
    }

    /**
     * @param  array<array-key, mixed>  $payload
     */
    private function errorCodeOf(array $payload): ?string
    {
        $error = $payload['error'] ?? null;

        if (! is_array($error)) {
            return null;
        }

        $code = $error['code'] ?? null;

        return is_int($code) || is_string($code) ? (string) $code : null;
    }

    /**
     * @param  array<array-key, mixed>  $payload
     */
    private function intOf(array $payload, string $key): ?int
    {
        $value = $payload[$key] ?? null;

        if (is_int($value) && $value >= 0) {
            return $value;
        }

        return is_string($value) && ctype_digit($value) ? (int) $value : null;
    }

    /**
     * @param  array<array-key, mixed>  $payload
     */
    private function stringOf(array $payload, string $key): ?string
    {
        $value = $payload[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
