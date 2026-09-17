<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\RefundOrigin;
use App\Enums\RefundStatus;
use App\Models\Payment;
use App\Models\PaymentRefund;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PaymentRefund>
 */
class PaymentRefundFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * По умолчанию — возврат административной части, принятый провайдером
     * и ждущий исполнения: удержание под него действует, баланс не тронут.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $uuid = Str::uuid()->toString();

        return [
            'payment_id' => Payment::factory()->paid(),
            'amount' => 100_00,
            'payout_amount' => 96_50,
            'fee_amount' => 3_50,
            'status' => RefundStatus::Pending,
            'origin' => RefundOrigin::Administration,
            'idempotency_key' => 'refund:'.$uuid,
            'provider_refund_id' => $uuid,
            'cancellation_reason' => null,
            'author_id' => null,
            'reason' => 'Заявление пользователя',
            'succeeded_at' => null,
        ];
    }

    /**
     * Возврат, исполненный провайдером.
     */
    public function succeeded(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => RefundStatus::Succeeded,
            'succeeded_at' => now(),
        ]);
    }

    /**
     * Возврат, который провайдер не исполнил.
     */
    public function canceled(string $reason = 'insufficient_funds'): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => RefundStatus::Canceled,
            'cancellation_reason' => $reason,
        ]);
    }

    /**
     * Возврат, сделанный в кабинете провайдера: комиссия не удерживалась,
     * поэтому выплата равна списанию, а автора и причины у него нет.
     */
    public function fromProviderDashboard(): static
    {
        return $this->state(fn (array $attributes): array => [
            'origin' => RefundOrigin::ProviderDashboard,
            'status' => RefundStatus::Succeeded,
            'amount' => 100_00,
            'payout_amount' => 100_00,
            'fee_amount' => 0,
            'author_id' => null,
            'reason' => null,
            'succeeded_at' => now(),
        ]);
    }

    /**
     * Возврат, ещё не дошедший до провайдера: идентификатора у него нет,
     * потому что запрос создания возврата ещё не ответил.
     */
    public function unsent(): static
    {
        return $this->state(fn (array $attributes): array => [
            'provider_refund_id' => null,
        ]);
    }
}
