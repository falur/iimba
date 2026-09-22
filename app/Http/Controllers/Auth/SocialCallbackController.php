<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\AuthenticateWithSocialAccount;
use App\Enums\SocialLoginStatus;
use App\Enums\SocialProvider;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\RedirectResponse;

/**
 * Возврат провайдера: операция входа решает судьбу возврата, а контроллер
 * переводит её итог в переадресацию. Ни один отказ не оставляет человека
 * без объяснения — сообщение уходит в сессию, и страница входа его читает.
 */
final class SocialCallbackController extends Controller
{
    public function __invoke(
        SocialProvider $provider,
        AuthenticateWithSocialAccount $authenticateWithSocialAccount,
        Guard $guard,
    ): RedirectResponse {
        $result = $authenticateWithSocialAccount->handle($provider);

        if ($result->isAuthenticated()) {
            $account = $guard->user();

            return redirect()->route(
                $account instanceof User && $account->hasCompletedProfile() ? 'app' : 'profile',
            );
        }

        return redirect()
            ->route('login')
            ->with(key: 'notice', value: $this->notice(status: $result->status, provider: $provider));
    }

    /**
     * Объяснение отказа. Про блокировку человек читает то же, что и при
     * прекращении сессии: состояние аккаунта у обоих путей одно.
     */
    private function notice(SocialLoginStatus $status, SocialProvider $provider): string
    {
        return match ($status) {
            SocialLoginStatus::DeclinedByPerson => sprintf('Вход через %s отменён.', $provider->title()),
            SocialLoginStatus::EmailMissing => sprintf(
                'У профиля %s нет подтверждённого адреса почты. Войдите по коду.',
                $provider->title(),
            ),
            SocialLoginStatus::AccountBlocked => 'Аккаунт заблокирован. По вопросам доступа напишите в поддержку.',
            SocialLoginStatus::ProviderAlreadyLinked => sprintf(
                'К этому адресу уже привязан другой профиль %s. Войдите по коду.',
                $provider->title(),
            ),
            SocialLoginStatus::ExchangeFailed, SocialLoginStatus::Authenticated => sprintf(
                'Не удалось войти через %s. Попробуйте ещё раз или войдите по коду.',
                $provider->title(),
            ),
        };
    }
}
