<?php

declare(strict_types=1);

namespace App\Integrations\Socialite;

use App\Data\Auth\SocialIdentityData;
use App\Data\Auth\SocialIdentityResultData;
use App\Enums\SocialProvider;
use App\Integrations\Contracts\SocialIdentityProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\Factory as Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Реализация входа через соцсеть на Socialite. Единственное место, знающее
 * о протоколе согласия VK ID и Яндекс OAuth, о составе их возврата и о том,
 * как их ответ превращается в личность. Запрос идёт напрямую, минуя прокси:
 * и провайдеры, и приложение находятся в РФ.
 *
 * Таймаут обращения приходит настройкой `services.<провайдер>.guzzle.timeout`:
 * оттуда его читает сам Socialite, собирая клиента провайдера.
 */
final class SocialiteIdentityProvider implements SocialIdentityProvider
{
    /**
     * Коды, которыми провайдер называет отказ самого человека в окне согласия.
     * Любой другой код решением человека не является: у провайдера сбой
     * на своей стороне либо приложению в его кабинете не выдано нужное право.
     *
     * @var array<int, string>
     */
    private const array DECLINED_BY_PERSON_ERRORS = ['access_denied', 'user_denied'];

    /**
     * Предел длины кода ошибки, уходящего в журнал: значение приходит
     * из адреса возврата, и его длину задаёт не приложение.
     */
    private const int ERROR_CODE_LIMIT = 64;

    public function __construct(
        private readonly Socialite $socialite,
        private readonly Request $request,
        private readonly LoggerInterface $logger,
    ) {}

    public function consentUrl(SocialProvider $provider): string
    {
        $driver = $this->socialite->driver($provider->value);
        $vkIdAuthenticationProvider = $provider->vkIdAuthenticationProvider();

        // Одноклассники и Mail отличаются от ВКонтакте только этим параметром:
        // приложение VK ID у всех троих одно, и оно же решает, чей вход открыть.
        if ($vkIdAuthenticationProvider !== null && $driver instanceof AbstractProvider) {
            $driver->with(['provider' => $vkIdAuthenticationProvider]);
        }

        return $driver->redirect()->getTargetUrl();
    }

    public function identity(SocialProvider $provider): SocialIdentityResultData
    {
        $error = trim($this->request->query->getString('error'));

        if ($error !== '') {
            return $this->returnedWithError(provider: $provider, error: $error);
        }

        try {
            $identity = $this->socialite->driver($provider->value)->user();
        } catch (Throwable $exception) {
            return $this->exchangeFailed(provider: $provider, reason: $exception::class);
        }

        $providerUserId = trim((string) $identity->getId());

        if ($providerUserId === '') {
            return $this->exchangeFailed(provider: $provider, reason: 'профиль без идентификатора');
        }

        return SocialIdentityResultData::received(new SocialIdentityData(
            providerUserId: $providerUserId,
            email: $this->cleaned($identity->getEmail()),
            name: $this->cleaned($identity->getName()),
        ));
    }

    /**
     * Возврат пришёл с ошибкой вместо кода: обменивать нечего, и остаётся
     * понять чья это ошибка. Отказ человека в окне согласия сбоем не является
     * и в журнал не идёт; любой другой код означает неработающую интеграцию,
     * и без записи владелец о ней не узнает. В журнал уходит только сам код:
     * `error_description` пишет провайдер, и в нём может оказаться что угодно.
     */
    private function returnedWithError(SocialProvider $provider, string $error): SocialIdentityResultData
    {
        if (in_array(needle: $error, haystack: self::DECLINED_BY_PERSON_ERRORS, strict: true)) {
            return SocialIdentityResultData::declined();
        }

        return $this->exchangeFailed(
            provider: $provider,
            reason: Str::limit(value: $error, limit: self::ERROR_CODE_LIMIT, end: ''),
        );
    }

    /**
     * Обмен не состоялся: вход не прошёл по вине провайдера или сети,
     * и повторение записи означает неработающую интеграцию. В журнал идут
     * только имя провайдера и причина — ни личности, ни параметров возврата.
     */
    private function exchangeFailed(SocialProvider $provider, string $reason): SocialIdentityResultData
    {
        $this->logger->error(message: 'Возврат провайдера входа не удалось обменять на личность.', context: [
            'provider' => $provider->value,
            'reason' => $reason,
        ]);

        return SocialIdentityResultData::failed();
    }

    /**
     * Пустое поле профиля и его отсутствие — одно и то же.
     */
    private function cleaned(?string $value): ?string
    {
        $cleaned = trim((string) $value);

        return $cleaned === '' ? null : $cleaned;
    }
}
