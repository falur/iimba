<?php

declare(strict_types=1);

namespace App\Livewire\App;

use App\Actions\Billing\StartTopUp;
use App\Models\User;
use App\Support\Money;
use Illuminate\Cache\RateLimiter;
use Illuminate\Config\Repository as Config;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;
use TallStackUi\Traits\Interactions;

/**
 * Шапка кабинета: баланс, кнопка пополнения и меню аккаунта. Кнопка стоит вне
 * сворачиваемого меню, поэтому пополнить баланс можно с любого экрана и любой
 * ширины. Модалка пополнения живёт здесь же: свой экран пополнения не нужен.
 */
final class AccountHeader extends Component
{
    use Interactions;

    /** Сколько попыток запустить пополнение аккаунт делает за минуту. */
    private const int TOP_UP_ATTEMPTS_PER_MINUTE = 3;

    /** Срок, на который считаются попытки. Секунды. */
    private const int TOP_UP_ATTEMPTS_DECAY_SECONDS = 60;

    public bool $showTopUp = false;

    /** Сумма пополнения в рублях, как её ввёл пользователь. */
    public string $amount = '';

    private Guard $guard;

    private RateLimiter $rateLimiter;

    private Config $config;

    /**
     * Зависимости приходят на каждом запросе: у Livewire-компонента конструктора нет.
     */
    public function boot(Guard $guard, RateLimiter $rateLimiter, Config $config): void
    {
        $this->guard = $guard;
        $this->rateLimiter = $rateLimiter;
        $this->config = $config;
    }

    /**
     * Минимальная сумма одного пополнения в копейках.
     */
    public function minimumTopUp(): int
    {
        return $this->config->integer('billing.minimum_top_up_kopecks');
    }

    /**
     * Правила ввода суммы. Минимум приходит из настроек, поэтому задаётся
     * методом, а не атрибутом: значение известно только во время работы.
     *
     * @return array<string, array<int, string>>
     */
    protected function rules(): array
    {
        return [
            'amount' => ['required', 'regex:/\A[0-9]+\z/', 'numeric', 'min:'.Money::toRublesString($this->minimumTopUp())],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'amount.regex' => 'Укажите сумму в целых рублях, без копеек.',
            'amount.min' => 'Минимальная сумма пополнения — '.number_format(
                num: intdiv(num1: $this->minimumTopUp() + 99, num2: 100),
                decimals: 0,
                decimal_separator: ',',
                thousands_separator: ' ',
            ).' рублей.',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return ['amount' => 'сумма'];
    }

    /**
     * Открыть модалку пополнения с суммой 1000 рублей.
     */
    public function openTopUp(): void
    {
        $this->resetErrorBag();
        $this->amount = '1000';
        $this->showTopUp = true;
    }

    /**
     * Подставить быструю сумму в то же поле, что и ручной ввод: путь ввода один.
     */
    public function useQuickAmount(int $kopecks): void
    {
        $this->resetErrorBag('amount');
        $this->amount = (string) intdiv(num1: $kopecks, num2: 100);
    }

    /**
     * Завести платёж и уйти на страницу оплаты провайдера. Частота попыток
     * ограничена по аккаунту: повтор нажатия не должен плодить платежи
     * у провайдера.
     */
    public function startTopUp(StartTopUp $startTopUp): void
    {
        $this->validate();

        $account = $this->account();

        if ($this->rateLimiter->tooManyAttempts(
            key: $this->topUpKey($account),
            maxAttempts: self::TOP_UP_ATTEMPTS_PER_MINUTE,
        )) {
            $this->addError(name: 'amount', message: 'Слишком много попыток пополнения. Повторите через минуту.');

            return;
        }

        $this->rateLimiter->hit(key: $this->topUpKey($account), decaySeconds: self::TOP_UP_ATTEMPTS_DECAY_SECONDS);

        $result = $startTopUp->handle(user: $account, amount: (int) Money::parseRubles($this->amount));

        if (! $result->isStarted || $result->confirmationUrl === null) {
            $this->showTopUp = false;

            $this->toast()
                ->error(
                    title: 'Платёж не создан',
                    description: 'Не удалось перейти к оплате. Попробуйте позже — баланс не изменился.',
                )
                ->send();

            return;
        }

        $this->redirect($result->confirmationUrl);
    }

    #[On('account-updated')]
    public function render(): View
    {
        $account = $this->account();
        $account->refresh();

        return view(view: 'livewire.app.account-header', data: [
            'name' => $account->name ?? $account->email,
            'balance' => $account->availableBalance(),
            'minimumTopUp' => $this->minimumTopUp(),
            'quickAmounts' => $this->quickAmounts(),
        ]);
    }

    /**
     * Быстрые суммы пополнения в копейках.
     *
     * @return array<int, int>
     */
    private function quickAmounts(): array
    {
        $amounts = [];

        foreach ($this->config->array('billing.quick_top_up_amounts_kopecks') as $amount) {
            if (is_int($amount)) {
                $amounts[] = $amount;
            }
        }

        return $amounts;
    }

    /**
     * Аккаунт текущего запроса. Заблокированному шапка не отдаётся.
     */
    private function account(): User
    {
        $account = $this->guard->user();
        abort_unless(boolean: $account instanceof User && ! $account->isBlocked(), code: 403);

        return $account;
    }

    private function topUpKey(User $account): string
    {
        return 'top-up:'.$account->id;
    }
}
