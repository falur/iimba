<?php

declare(strict_types=1);

namespace App\Data\Auth;

use App\Enums\LoginCodeIssueStatus;
use Spatie\LaravelData\Data;

/**
 * Итог выдачи кода. `retryAfterSeconds` заполнен только тогда, когда сработало ограничение.
 */
final class LoginCodeIssueResultData extends Data
{
    public function __construct(
        public LoginCodeIssueStatus $status,
        public ?int $retryAfterSeconds = null,
    ) {}

    public static function issued(): self
    {
        return new self(LoginCodeIssueStatus::Issued);
    }

    public static function tooSoon(int $retryAfterSeconds): self
    {
        return new self(LoginCodeIssueStatus::TooSoon, $retryAfterSeconds);
    }

    public static function sourceLimited(int $retryAfterSeconds): self
    {
        return new self(LoginCodeIssueStatus::SourceLimited, $retryAfterSeconds);
    }

    public function isIssued(): bool
    {
        return $this->status === LoginCodeIssueStatus::Issued;
    }
}
