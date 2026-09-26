<?php

declare(strict_types=1);

namespace App\Data\Auth;

use App\Enums\SocialLoginStatus;
use Spatie\LaravelData\Data;

/**
 * Что принёс возврат провайдера: либо личность, либо причину отказа.
 * Недоступность провайдера и неразобранный ответ приходят состоянием,
 * а не исключением, — тогда отказ человека в окне провайдера и сбой обмена
 * обрабатываются одинаково, одним разбором результата.
 */
final class SocialIdentityResultData extends Data
{
    public function __construct(
        public ?SocialIdentityData $identity = null,
        public ?SocialLoginStatus $refusal = null,
    ) {}

    public static function received(SocialIdentityData $identity): self
    {
        return new self(identity: $identity);
    }

    /**
     * Человек отказал в окне провайдера: возврат пришёл без согласия.
     */
    public static function declined(): self
    {
        return new self(refusal: SocialLoginStatus::DeclinedByPerson);
    }

    /**
     * Обмен возврата на личность не удался: сбой сети, неожиданный ответ,
     * несовпавшее состояние запроса.
     */
    public static function failed(): self
    {
        return new self(refusal: SocialLoginStatus::ExchangeFailed);
    }
}
