<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Data\Auth\SocialIdentityData;
use App\Data\Auth\SocialLoginResultData;
use App\Enums\SocialLoginStatus;
use App\Enums\SocialProvider;
use App\Integrations\Contracts\SocialIdentityProvider;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\ConnectionInterface;
use Lorisleiva\Actions\Concerns\AsAction;
use Psr\Log\LoggerInterface;

/**
 * Вход через соцсеть: возврат провайдера превращается в вошедший аккаунт
 * или в объяснимый отказ.
 *
 * Аккаунт опознаётся адресом почты, и это единственный признак, по которому
 * личность из соцсети сходится с уже заведённым аккаунтом. Поэтому личность
 * без адреса ни аккаунта не создаёт, ни привязки не делает.
 */
final class AuthenticateWithSocialAccount
{
    use AsAction;

    public function __construct(
        private readonly SocialIdentityProvider $identityProvider,
        private readonly StatefulGuard $guard,
        private readonly Session $session,
        private readonly ConnectionInterface $connection,
        private readonly LoggerInterface $logger,
    ) {}

    public function handle(SocialProvider $provider): SocialLoginResultData
    {
        $result = $this->identityProvider->identity($provider);
        $identity = $result->identity;

        if (! $identity instanceof SocialIdentityData) {
            return SocialLoginResultData::of($result->refusal ?? SocialLoginStatus::ExchangeFailed);
        }

        $email = mb_strtolower(trim((string) $identity->email));

        if ($email === '') {
            // Указывает на неверные права приложения в кабинете провайдера,
            // а не на ошибку одного человека.
            $this->logger->warning(message: 'Профиль провайдера входа пришёл без адреса почты.', context: [
                'provider' => $provider->value,
            ]);

            return SocialLoginResultData::of(SocialLoginStatus::EmailMissing);
        }

        $link = SocialAccount::query()
            ->where(column: 'provider', operator: '=', value: $provider)
            ->where(column: 'provider_user_id', operator: '=', value: $identity->providerUserId)
            ->first();

        if ($link instanceof SocialAccount) {
            return $this->loginLinkedAccount($link->user);
        }

        $account = User::query()->where(column: 'email', operator: '=', value: $email)->first();

        if ($account instanceof User) {
            return $this->linkKnownAccount(account: $account, provider: $provider, identity: $identity);
        }

        return $this->login($this->createAccount(email: $email, provider: $provider, identity: $identity));
    }

    /**
     * Профиль уже привязан: остаётся впустить его аккаунт.
     */
    private function loginLinkedAccount(User $account): SocialLoginResultData
    {
        if ($account->isBlocked()) {
            return SocialLoginResultData::of(SocialLoginStatus::AccountBlocked);
        }

        return $this->login($account);
    }

    /**
     * Аккаунт с этим адресом уже есть: профиль соцсети привязывается к нему,
     * и человек входит в свой прежний аккаунт вместе с балансом и историей.
     * Имя аккаунта профиль не переписывает: имя принадлежит человеку.
     */
    private function linkKnownAccount(User $account, SocialProvider $provider, SocialIdentityData $identity): SocialLoginResultData
    {
        if ($account->isBlocked()) {
            return SocialLoginResultData::of(SocialLoginStatus::AccountBlocked);
        }

        $taken = $account->socialAccounts()
            ->where(column: 'provider', operator: '=', value: $provider)
            ->exists();

        if ($taken) {
            // Второй профиль той же соцсети на один адрес выходит за рамки
            // ошибки одного человека: у аккаунта одна привязка на провайдера.
            $this->logger->warning(message: 'К аккаунту уже привязан другой профиль этого провайдера входа.', context: [
                'provider' => $provider->value,
            ]);

            return SocialLoginResultData::of(SocialLoginStatus::ProviderAlreadyLinked);
        }

        $this->link(account: $account, provider: $provider, identity: $identity);

        return $this->login($account);
    }

    /**
     * Первый вход неизвестным профилем. Аккаунт и привязка создаются одной
     * транзакцией: аккаунта без привязки этот путь не оставляет.
     */
    private function createAccount(string $email, SocialProvider $provider, SocialIdentityData $identity): User
    {
        return $this->connection->transaction(function () use ($email, $provider, $identity): User {
            $account = new User;
            $account->email = $email;
            $account->name = $identity->name;
            $account->save();

            $this->link(account: $account, provider: $provider, identity: $identity);

            return $account;
        });
    }

    private function link(User $account, SocialProvider $provider, SocialIdentityData $identity): void
    {
        $link = new SocialAccount;
        $link->user()->associate($account);
        $link->provider = $provider;
        $link->provider_user_id = $identity->providerUserId;
        $link->save();
    }

    /**
     * Отметка входа и выдача сессии — общий конец всех успешных путей,
     * такой же, как у входа по коду. Адрес пришёл подтверждённым от соцсети,
     * поэтому подтверждение адреса ставится здесь же.
     */
    private function login(User $account): SocialLoginResultData
    {
        $account->email_verified_at = now();
        $account->last_login_at = now();
        $account->save();

        $this->guard->login(user: $account, remember: true);
        $this->session->regenerate();

        return SocialLoginResultData::authenticated();
    }
}
