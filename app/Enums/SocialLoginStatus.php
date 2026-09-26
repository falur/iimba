<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Итог входа через соцсеть — по строке таблицы целевого алгоритма. Каждый
 * отказ отличим от прочих: человек должен понять, что произошло и что делать
 * дальше, а не увидеть общее «не получилось».
 */
enum SocialLoginStatus: string
{
    /** Личность принята, аккаунт аутентифицирован. */
    case Authenticated = 'authenticated';

    /** Человек отказал в окне провайдера: возврат пришёл без согласия. */
    case DeclinedByPerson = 'declined_by_person';

    /** Обмен возврата на личность не удался: сбой сети, неожиданный ответ, несовпавшее состояние запроса. */
    case ExchangeFailed = 'exchange_failed';

    /** У профиля провайдера нет подтверждённого адреса почты: опознавать аккаунт нечем. */
    case EmailMissing = 'email_missing';

    /** Аккаунт заблокирован: соцсеть вход не открывает ни по привязке, ни по совпадению адреса. */
    case AccountBlocked = 'account_blocked';

    /** К адресу аккаунта уже привязан другой профиль этого же провайдера. */
    case ProviderAlreadyLinked = 'provider_already_linked';

    /**
     * Состоялся ли вход.
     */
    public function isAuthenticated(): bool
    {
        return $this === self::Authenticated;
    }
}
