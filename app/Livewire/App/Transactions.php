<?php

declare(strict_types=1);

namespace App\Livewire\App;

use App\Actions\Billing\ApplyPaymentState;
use App\Enums\BalanceOperationType;
use App\Enums\PaymentStatus;
use App\Integrations\Contracts\PaymentProvider;
use App\Models\AudioGeneration;
use App\Models\ChatMessage;
use App\Models\ImageGeneration;
use App\Models\Payment;
use App\Models\User;
use App\Models\VideoGeneration;
use App\Support\Money;
use App\Support\Seo\Seo;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use TallStackUi\Traits\Interactions;

#[Layout('components.layouts.app')]
#[Title('История транзакций')]
final class Transactions extends Component
{
    use Interactions;
    use WithPagination;

    /**
     * Идентификатор платежа из адреса возврата с оплаты. Источником состояния
     * он не служит: по нему платёж только находится, а фактическое состояние
     * спрашивается у провайдера.
     */
    #[Url]
    public ?int $payment = null;

    private Guard $guard;

    private PaymentProvider $paymentProvider;

    private ApplyPaymentState $applyPaymentState;

    public function boot(
        Guard $guard,
        PaymentProvider $paymentProvider,
        ApplyPaymentState $applyPaymentState,
    ): void {
        $this->guard = $guard;
        $this->paymentProvider = $paymentProvider;
        $this->applyPaymentState = $applyPaymentState;
    }

    /**
     * Возврат с оплаты: применить фактическое состояние платежа и показать
     * итог. Чужой платёж в адресе не применяет ничего — запрос просто
     * не находит его среди платежей аккаунта.
     */
    public function mount(): void
    {
        if ($this->payment === null) {
            return;
        }

        $account = $this->guard->user();

        if (! $account instanceof User) {
            return;
        }

        $payment = Payment::query()
            ->whereKey($this->payment)
            ->where(column: 'user_id', operator: '=', value: $account->id)
            ->first();

        if (! $payment instanceof Payment) {
            return;
        }

        if ($payment->isPending() && $payment->provider_payment_id !== null) {
            $state = $this->paymentProvider->paymentState($payment->provider_payment_id);
            $payment = $this->applyPaymentState->handle(paymentId: $payment->id, state: $state) ?? $payment;
        }

        $this->reportPaymentResult($payment);
    }

    /**
     * Итог платежа сообщением поверх страницы.
     */
    private function reportPaymentResult(Payment $payment): void
    {
        match ($payment->status) {
            PaymentStatus::Paid => $this->toast()->success(
                title: 'Баланс пополнен',
                description: 'Зачислено '.Money::format($payment->amount).'.',
            )->send(),
            PaymentStatus::Canceled => $this->toast()->error(
                title: 'Платёж не прошёл',
                description: $this->cancellationMessage($payment->cancellation_reason),
            )->send(),
            PaymentStatus::Pending => $this->toast()->info(
                title: 'Оплата ещё подтверждается',
                description: 'Как только банк подтвердит платёж, баланс пополнится сам.',
            )->send(),
        };
    }

    /**
     * Причина отказа человеческими словами. Провайдер называет её не всегда,
     * а незнакомый код показывать бессмысленно: тогда причина не называется.
     */
    private function cancellationMessage(?string $reason): ?string
    {
        return match ($reason) {
            Payment::EXPIRED_CANCELLATION_REASON => 'Время на оплату истекло. Попробуйте пополнить баланс заново.',
            Payment::PROVIDER_UNAVAILABLE_CANCELLATION_REASON => 'Платёж не удалось создать. Попробуйте позже.',
            'payment_expired' => 'Время на оплату истекло. Попробуйте пополнить баланс заново.',
            'canceled_by_merchant', 'merchant_canceled' => 'Платёж отменён. Деньги не списаны.',
            'insufficient_funds' => 'На карте недостаточно средств.',
            'card_expired' => 'Срок действия карты истёк.',
            'invalid_card_number', 'invalid_csc' => 'Данные карты не приняты банком.',
            'issuer_unavailable', 'call_issuer' => 'Банк не подтвердил оплату. Попробуйте другой способ оплаты.',
            'general_decline' => 'Банк отклонил платёж.',
            default => null,
        };
    }

    public function render(Guard $guard, Seo $seo): View
    {
        $seo->make(
            title: 'История транзакций — ИИмба',
            description: 'Операции по балансу аккаунта ИИмбы.',
            keywords: 'история транзакций ИИмбы',
            robots: 'noindex,follow',
            canonical: null,
            og: null,
            twitter: null,
        );

        $account = $guard->user();
        abort_unless(boolean: $account instanceof User && $account->hasCompletedProfile() && ! $account->isBlocked(), code: 403);

        $operations = $account->balanceOperations()
            ->whereIn(column: 'type', values: array_filter(array: BalanceOperationType::cases(), callback: fn (BalanceOperationType $type): bool => $type->isVisibleToUser()))
            ->with(['subject' => function (Relation $subject): void {
                if ($subject instanceof MorphTo) {
                    $subject->morphWith([
                        ChatMessage::class => ['chat'],
                        ImageGeneration::class => [],
                        VideoGeneration::class => [],
                        AudioGeneration::class => [],
                    ]);
                }
            }])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20);

        return view(view: 'livewire.app.transactions', data: [
            'operations' => $operations,
            'accountId' => $account->id,
        ]);
    }
}
