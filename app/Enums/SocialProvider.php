<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Соцсеть, через которую человек входит. Значение совпадает с именем драйвера
 * Socialite и с ключом раздела `services`, поэтому адрес маршрута, настройка
 * и драйвер называют провайдера одинаково.
 */
enum SocialProvider: string
{
    /** ВКонтакте по протоколу VK ID. */
    case VkId = 'vkid';

    /** Яндекс OAuth. */
    case Yandex = 'yandex';

    /**
     * Название соцсети для человека: оно уходит в кнопку входа и в сообщение
     * об отказе.
     */
    public function title(): string
    {
        return match ($this) {
            self::VkId => 'ВКонтакте',
            self::Yandex => 'Яндекс',
        };
    }
}
