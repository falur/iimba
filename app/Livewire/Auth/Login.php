<?php

declare(strict_types=1);

namespace App\Livewire\Auth;

use App\Actions\Auth\RequestLoginCode;
use App\Actions\Auth\VerifyLoginCode;
use App\Data\Auth\LoginCodeRequestData;
use App\Data\Auth\LoginCodeVerificationRequestData;
use App\Enums\LoginCodeVerificationStatus;
use App\Enums\SocialProvider;
use App\Models\User;
use App\Support\Seo\Seo;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiter;
use Illuminate\Config\Repository as Config;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\Session\Session;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Psr\Log\LoggerInterface;

/**
 * Вход по одноразовому коду. Два шага одной страницы: ввод адреса и ввод кода.
 * Ответ на ввод адреса одинаков независимо от того, существует ли аккаунт.
 */
#[Layout('components.layouts.guest')]
#[Title('Вход')]
final class Login extends Component
{
    /** Шаг ввода адреса. */
    public const string STEP_EMAIL = 'email';

    /** Шаг ввода кода. */
    public const string STEP_CODE = 'code';

    #[Validate('required|email|max:255', as: 'адрес почты')]
    public string $email = '';

    #[Validate('required|digits:6', as: 'код')]
    public string $code = '';

    public string $step = self::STEP_EMAIL;

    /** Сколько попыток ввода кода осталось; null — пока не ошибались. */
    public ?int $remainingAttempts = null;

    /** Через сколько секунд можно запросить код повторно. */
    public ?int $resendAvailableIn = null;

    public string $notice = '';

    private Guard $guard;

    private Session $session;

    private Request $httpRequest;

    private RateLimiter $rateLimiter;

    private LoggerInterface $logger;

    private Config $config;

    /**
     * Зависимости приходят на каждом запросе: у Livewire-компонента конструктора нет.
     */
    public function boot(
        Guard $guard,
        Session $session,
        Request $httpRequest,
        RateLimiter $rateLimiter,
        LoggerInterface $logger,
        Config $config,
    ): void {
        $this->guard = $guard;
        $this->session = $session;
        $this->httpRequest = $httpRequest;
        $this->rateLimiter = $rateLimiter;
        $this->logger = $logger;
        $this->config = $config;
    }

    /**
     * Вход не нужен тому, кто уже вошёл.
     */
    public function mount(): ?RedirectResponse
    {
        if ($this->guard->check()) {
            return redirect()->route('home');
        }

        $notice = $this->session->get('notice');
        $this->notice = is_string($notice) ? $notice : '';

        return null;
    }

    /**
     * Первый шаг: запросить код на введённый адрес.
     */
    public function requestCode(RequestLoginCode $requestLoginCode): void
    {
        $this->validateOnly('email');

        if (! $this->issueCode($requestLoginCode)) {
            return;
        }

        $this->step = self::STEP_CODE;
        $this->code = '';
        $this->remainingAttempts = null;
        $this->notice = 'Письмо уже в пути. Если его нет во входящих, проверьте папку «Спам».';
    }

    /**
     * Повторная отправка кода на тот же адрес.
     */
    public function resendCode(RequestLoginCode $requestLoginCode): void
    {
        if (! $this->issueCode($requestLoginCode)) {
            return;
        }

        $this->code = '';
        $this->remainingAttempts = null;
        $this->resetErrorBag('code');
        $this->notice = 'Новый код отправлен. Предыдущий больше не действует.';
    }

    /**
     * Второй шаг: сверить код и войти. Постоянный код не истекает и попытками
     * не расходуется, поэтому перебор ограничивает часовой предел попыток на адрес.
     */
    public function verifyCode(VerifyLoginCode $verifyLoginCode): ?RedirectResponse
    {
        $this->validateOnly('code');

        $email = mb_strtolower(trim($this->email));

        if (! $this->passesPermanentCodeHourlyLimit($email)) {
            return null;
        }

        $result = $verifyLoginCode->handle(
            new LoginCodeVerificationRequestData(email: $this->email, code: $this->code),
        );

        if ($result->isAuthenticated()) {
            $this->rateLimiter->clear($this->permanentCodeKey($email));

            $account = $this->guard->user();

            return redirect()->route(
                $account instanceof User && $account->hasCompletedProfile() ? 'app' : 'profile',
            );
        }

        if ($result->status === LoginCodeVerificationStatus::PermanentCodeRejected) {
            $this->registerPermanentCodeFailure($email);

            return null;
        }

        if ($result->status->requiresNewCode()) {
            $this->returnToEmailStep($result->status->value);

            return null;
        }

        $this->remainingAttempts = $result->remainingAttempts;
        $this->addError(name: 'code', message: sprintf(
            'Неверный код. Осталось попыток: %d.',
            $result->remainingAttempts ?? 0,
        ));

        return null;
    }

    public function render(Seo $seo): View
    {
        $seo->make(
            title: 'Вход — ИИмба',
            description: 'Вход в ИИмбу по коду из письма.',
            keywords: 'вход в ИИмбу',
            robots: 'noindex,follow',
            canonical: null,
            og: null,
            twitter: null,
        );

        return view(view: 'livewire.auth.login', data: [
            'socialProviders' => $this->configuredSocialProviders(),
        ]);
    }

    /**
     * Соцсети, через которые вход возможен: без учётных данных провайдера
     * вход не состоится, и мёртвая кнопка на странице хуже её отсутствия.
     *
     * @return array<int, SocialProvider>
     */
    private function configuredSocialProviders(): array
    {
        return array_values(array_filter(
            array: SocialProvider::cases(),
            callback: fn (SocialProvider $provider): bool => $this->config->string(
                sprintf('services.%s.client_id', $provider->value),
            ) !== '',
        ));
    }

    /**
     * Общая часть первого шага и повторной отправки. Частоту запросов ограничивает
     * точка входа: адрес не чаще раза в минуту, источник — не больше нормы за час.
     */
    private function issueCode(RequestLoginCode $requestLoginCode): bool
    {
        $this->notice = '';
        $this->resendAvailableIn = null;

        $email = mb_strtolower(trim($this->email));
        $requestSource = $this->httpRequest->ip() ?? 'unknown';

        if (! $this->passesEmailInterval($email)) {
            return false;
        }

        if (! $this->passesSourceHourlyLimit($requestSource)) {
            return false;
        }

        $this->rateLimiter->hit(key: $this->emailKey($email), decaySeconds: $this->resendIntervalSeconds());
        $this->rateLimiter->hit(
            key: $this->sourceKey($requestSource),
            decaySeconds: CarbonImmutable::SECONDS_PER_MINUTE * CarbonImmutable::MINUTES_PER_HOUR,
        );

        $requestLoginCode->handle(
            new LoginCodeRequestData(email: $this->email, requestSource: $requestSource),
        );

        return true;
    }

    /**
     * Слишком ранний повтор — обычное поведение человека, в журнал не идёт.
     */
    private function passesEmailInterval(string $email): bool
    {
        if (! $this->rateLimiter->tooManyAttempts(key: $this->emailKey($email), maxAttempts: 1)) {
            return true;
        }

        $this->resendAvailableIn = $this->rateLimiter->availableIn($this->emailKey($email));
        $this->addError(name: 'email', message: sprintf(
            'Код на этот адрес уже отправляли. Повторить можно через %d с.',
            $this->resendAvailableIn,
        ));

        return false;
    }

    /**
     * Исчерпанный лимит источника задевает уже не одного человека, поэтому попадает в журнал.
     */
    private function passesSourceHourlyLimit(string $requestSource): bool
    {
        if (! $this->rateLimiter->tooManyAttempts(key: $this->sourceKey($requestSource), maxAttempts: $this->sourceHourlyLimit())) {
            return true;
        }

        $this->logger->warning(message: 'Исчерпан часовой лимит выдачи кодов для источника запросов.', context: [
            'request_source' => $requestSource,
        ]);

        $this->resendAvailableIn = $this->rateLimiter->availableIn($this->sourceKey($requestSource));
        $this->addError(name: 'email', message: sprintf(
            'Слишком много запросов кода. Повторить можно через %d мин.',
            (int) ceil($this->resendAvailableIn / 60),
        ));

        return false;
    }

    /**
     * Исчерпанный предел попыток отвергает ввод, не тратя попытку: постоянный код
     * подбирают перебором, и это уже не ошибка одного человека, поэтому отказ идёт в журнал.
     */
    private function passesPermanentCodeHourlyLimit(string $email): bool
    {
        $key = $this->permanentCodeKey($email);

        if (! $this->rateLimiter->tooManyAttempts(key: $key, maxAttempts: $this->permanentCodeHourlyAttempts())) {
            return true;
        }

        $this->logger->warning(message: 'Исчерпан часовой предел попыток ввода постоянного кода.', context: [
            'request_source' => $this->httpRequest->ip() ?? 'unknown',
        ]);

        $this->addPermanentCodeLimitError($key);

        return false;
    }

    /**
     * Отвергнутый постоянный код тратит попытку часового предела. Пока попытки
     * остались, человек видит то же сообщение, что и при неверном одноразовом коде.
     */
    private function registerPermanentCodeFailure(string $email): void
    {
        $key = $this->permanentCodeKey($email);

        $this->rateLimiter->hit(
            key: $key,
            decaySeconds: CarbonImmutable::SECONDS_PER_MINUTE * CarbonImmutable::MINUTES_PER_HOUR,
        );

        $this->remainingAttempts = $this->rateLimiter->remaining(key: $key, maxAttempts: $this->permanentCodeHourlyAttempts());

        if ($this->remainingAttempts > 0) {
            $this->addError(name: 'code', message: sprintf(
                'Неверный код. Осталось попыток: %d.',
                $this->remainingAttempts,
            ));

            return;
        }

        $this->addPermanentCodeLimitError($key);
    }

    private function addPermanentCodeLimitError(string $key): void
    {
        $this->addError(name: 'code', message: sprintf(
            'Слишком много попыток ввода кода. Повторить можно через %d мин.',
            max(1, (int) ceil($this->rateLimiter->availableIn($key) / CarbonImmutable::SECONDS_PER_MINUTE)),
        ));
    }

    private function resendIntervalSeconds(): int
    {
        return $this->config->integer('auth.login_code.resend_interval_seconds');
    }

    private function sourceHourlyLimit(): int
    {
        return $this->config->integer('auth.login_code.source_hourly_limit');
    }

    private function permanentCodeHourlyAttempts(): int
    {
        return $this->config->integer('auth.login_code.permanent_code_hourly_attempts');
    }

    private function emailKey(string $email): string
    {
        return 'login-code:email:'.sha1($email);
    }

    private function sourceKey(string $requestSource): string
    {
        return 'login-code:source:'.sha1($requestSource);
    }

    private function permanentCodeKey(string $email): string
    {
        return 'login-code:permanent:'.sha1($email);
    }

    /**
     * Вернуть на первый шаг с требованием запросить новый код.
     */
    private function returnToEmailStep(string $reason): void
    {
        $this->step = self::STEP_EMAIL;
        $this->code = '';
        $this->remainingAttempts = null;
        $this->resetErrorBag();

        $this->notice = match ($reason) {
            'expired' => 'Срок действия кода истёк. Запросите новый код.',
            'attempts_exhausted' => 'Попытки ввода кода исчерпаны. Запросите новый код.',
            default => 'Действующего кода нет. Запросите новый код.',
        };
    }
}
