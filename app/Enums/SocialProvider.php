<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Соцсеть, через которую человек входит. Значение совпадает с именем драйвера
 * Socialite и с ключом раздела `services`, поэтому адрес маршрута, настройка
 * и драйвер называют провайдера одинаково.
 *
 * Порядок объявления задаёт порядок кнопок на странице входа.
 */
enum SocialProvider: string
{
    /** Яндекс OAuth. */
    case Yandex = 'yandex';

    /** Mail через VK ID. */
    case MailRu = 'mail_ru';

    /** ВКонтакте по протоколу VK ID. */
    case VkId = 'vkid';

    /** Одноклассники через VK ID. */
    case OkRu = 'ok_ru';

    /**
     * Название соцсети для человека: оно уходит в кнопку входа и в сообщение
     * об отказе.
     */
    public function title(): string
    {
        return match ($this) {
            self::Yandex => 'Яндекс',
            self::MailRu => 'Mail',
            self::VkId => 'ВКонтакте',
            self::OkRu => 'Одноклассники',
        };
    }

    /**
     * Провайдер аутентификации VK ID: одно приложение VK ID пускает человека
     * по аккаунту ВКонтакте, Одноклассников или Mail, и выбор способа приходит
     * параметром страницы согласия. Яндекс к VK ID отношения не имеет и такого
     * параметра не знает — у него значения нет.
     */
    public function vkIdAuthenticationProvider(): ?string
    {
        return match ($this) {
            self::Yandex => null,
            self::MailRu, self::VkId, self::OkRu => $this->value,
        };
    }
}
