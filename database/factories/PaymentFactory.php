<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * По умолчанию — платёж, ждущий оплаты: он уже заведён у провайдера,
     * и пользователь ушёл на страницу оплаты.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $uuid = Str::uuid()->toString();

        return [
            'user_id' => User::factory(),
            'amount' => 500_00,
            'status' => PaymentStatus::Pending,
            'idempotency_key' => 'topup:'.$uuid,
            'provider_payment_id' => $uuid,
            'confirmation_url' => 'https://yoomoney.ru/checkout/payments/v2/contract?orderId='.$uuid,
            'cancellation_reason' => null,
            'paid_at' => null,
        ];
    }

    /**
     * Платёж, оплата которого подтверждена.
     */
    public function paid(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PaymentStatus::Paid,
            'paid_at' => now(),
        ]);
    }

    /**
     * Платёж, оплата которого не состоялась.
     */
    public function canceled(string $reason = 'canceled_by_merchant'): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => PaymentStatus::Canceled,
            'cancellation_reason' => $reason,
        ]);
    }

    /**
     * Платёж, ещё не дошедший до провайдера: идентификатора и адреса оплаты
     * у него нет, потому что запрос создания платежа ещё не ответил.
     */
    public function unsent(): static
    {
        return $this->state(fn (array $attributes): array => [
            'provider_payment_id' => null,
            'confirmation_url' => null,
        ]);
    }
}
