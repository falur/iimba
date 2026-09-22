<?php

declare(strict_types=1);

namespace App\Data\Telegram;

use Spatie\LaravelData\Data;

/**
 * Ответ Telegram на регистрацию или снятие адреса вебхука. Как и у отправки,
 * недоступность выражается состоянием ответа: команду выката не должно ронять
 * исключение — ей достаточно назвать причину и вернуть код отказа.
 */
final class WebhookRegistrationResultData extends Data
{
    /**
     * @param  string|null  $description  причина отказа словами Telegram
     */
    public function __construct(
        public bool $isApplied,
        public ?string $description = null,
    ) {}

    public static function applied(): self
    {
        return new self(isApplied: true);
    }

    public static function failed(?string $description = null): self
    {
        return new self(isApplied: false, description: $description);
    }
}
