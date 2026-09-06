<?php

declare(strict_types=1);

namespace App\Integrations\OpenRouter;

use Generator;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/**
 * Чтение ответа провайдера как потока событий. Тело приходит частями, поэтому
 * прочитанное накапливается в буфере и разбирается на строки: комментарии
 * и пустые разделители пропускаются, `[DONE]` завершает поток.
 */
final class ServerSentEventStream
{
    /** Размер одного чтения из потока. */
    private const int READ_LENGTH = 8192;

    /** Признак конца потока в протоколе провайдера. */
    private const string DONE = '[DONE]';

    /** Префикс строки с полезной нагрузкой события. */
    private const string DATA_PREFIX = 'data:';

    /**
     * Полезная нагрузка событий по мере поступления.
     *
     * @return Generator<int, string>
     *
     * @throws ChatStreamInterruptedException когда чтение оборвалось
     */
    public function events(StreamInterface $body): Generator
    {
        $buffer = '';

        while (! $this->isFinished($body)) {
            $chunk = $this->read($body);

            if ($chunk === '') {
                break;
            }

            $buffer .= $chunk;

            while (($lineBreak = strpos(haystack: $buffer, needle: "\n")) !== false) {
                $line = substr(string: $buffer, offset: 0, length: $lineBreak);
                $buffer = substr(string: $buffer, offset: $lineBreak + 1);

                $payload = $this->payloadOf($line);

                if ($payload === self::DONE) {
                    return;
                }

                if ($payload !== null) {
                    yield $payload;
                }
            }
        }

        $payload = $this->payloadOf($buffer);

        if ($payload !== null && $payload !== self::DONE) {
            yield $payload;
        }
    }

    /**
     * Полезная нагрузка строки события или `null`, если строка её не несёт.
     */
    private function payloadOf(string $line): ?string
    {
        $trimmed = rtrim(string: $line, characters: "\r");

        if (! str_starts_with(haystack: $trimmed, needle: self::DATA_PREFIX)) {
            return null;
        }

        $payload = trim(substr(string: $trimmed, offset: strlen(self::DATA_PREFIX)));

        return $payload === '' ? null : $payload;
    }

    /**
     * @throws ChatStreamInterruptedException
     */
    private function read(StreamInterface $body): string
    {
        try {
            return $body->read(self::READ_LENGTH);
        } catch (RuntimeException $exception) {
            throw new ChatStreamInterruptedException(
                message: $exception->getMessage(),
                isTimeout: $this->looksLikeTimeout($exception->getMessage()),
                previous: $exception,
            );
        }
    }

    /**
     * @throws ChatStreamInterruptedException
     */
    private function isFinished(StreamInterface $body): bool
    {
        try {
            return $body->eof();
        } catch (RuntimeException $exception) {
            throw new ChatStreamInterruptedException(
                message: $exception->getMessage(),
                isTimeout: $this->looksLikeTimeout($exception->getMessage()),
                previous: $exception,
            );
        }
    }

    /**
     * Истёкший срок ожидания и разорванное соединение приходят одним типом
     * исключения, а различает их только текст сообщения транспорта.
     */
    private function looksLikeTimeout(string $message): bool
    {
        $normalized = mb_strtolower($message);

        return str_contains(haystack: $normalized, needle: 'timed out')
            || str_contains(haystack: $normalized, needle: 'timeout');
    }
}
