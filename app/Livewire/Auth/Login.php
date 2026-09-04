<?php

declare(strict_types=1);

namespace App\Livewire\Auth;

use App\Actions\Auth\RequestLoginCode;
use App\Actions\Auth\VerifyLoginCode;
use App\Data\Auth\LoginCodeIssueResultData;
use App\Data\Auth\LoginCodeRequestData;
use App\Data\Auth\LoginCodeVerificationRequestData;
use App\Enums\LoginCodeIssueStatus;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;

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

    /**
     * Вход не нужен тому, кто уже вошёл.
     */
    public function mount(): ?RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('home');
        }

        $notice = session('notice');
        $this->notice = is_string($notice) ? $notice : '';

        return null;
    }

    /**
     * Первый шаг: запросить код на введённый адрес.
     */
    public function requestCode(): void
    {
        $this->validateOnly('email');

        $result = $this->issueCode();

        if (! $result->isIssued()) {
            return;
        }

        $this->step = self::STEP_CODE;
        $this->code = '';
        $this->remainingAttempts = null;
        $this->notice = 'Если адрес указан верно, код уже отправлен на него. Код действует 10 минут.';
    }

    /**
     * Повторная отправка кода на тот же адрес.
     */
    public function resendCode(): void
    {
        $result = $this->issueCode();

        if (! $result->isIssued()) {
            return;
        }

        $this->code = '';
        $this->remainingAttempts = null;
        $this->resetErrorBag('code');
        $this->notice = 'Новый код отправлен. Предыдущий больше не действует.';
    }

    /**
     * Второй шаг: сверить код и войти.
     */
    public function verifyCode(): ?RedirectResponse
    {
        $this->validateOnly('code');

        $result = VerifyLoginCode::run(
            new LoginCodeVerificationRequestData(email: $this->email, code: $this->code),
        );

        if ($result->isAuthenticated()) {
            $account = Auth::user();

            return redirect()->route(
                $account instanceof User && $account->hasCompletedProfile() ? 'app' : 'profile',
            );
        }

        if ($result->status->requiresNewCode()) {
            $this->returnToEmailStep($result->status->value);

            return null;
        }

        $this->remainingAttempts = $result->remainingAttempts;
        $this->addError('code', sprintf(
            'Неверный код. Осталось попыток: %d.',
            $result->remainingAttempts ?? 0,
        ));

        return null;
    }

    public function render(): View
    {
        return view('livewire.auth.login');
    }

    /**
     * Общая часть первого шага и повторной отправки.
     */
    private function issueCode(): LoginCodeIssueResultData
    {
        $this->notice = '';
        $this->resendAvailableIn = null;

        $result = RequestLoginCode::run(
            new LoginCodeRequestData(email: $this->email, requestSource: request()->ip() ?? 'unknown'),
        );

        if ($result->status === LoginCodeIssueStatus::TooSoon) {
            $this->resendAvailableIn = $result->retryAfterSeconds;
            $this->addError('email', sprintf(
                'Код на этот адрес уже отправляли. Повторить можно через %d с.',
                $result->retryAfterSeconds ?? 0,
            ));
        }

        if ($result->status === LoginCodeIssueStatus::SourceLimited) {
            $this->resendAvailableIn = $result->retryAfterSeconds;
            $this->addError('email', sprintf(
                'Слишком много запросов кода. Повторить можно через %d мин.',
                (int) ceil(($result->retryAfterSeconds ?? 0) / 60),
            ));
        }

        return $result;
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
