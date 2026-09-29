<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Data\Seo\OgData;
use App\Data\Seo\SeoImageData;
use App\Data\Seo\TwitterData;
use App\Support\Seo\Seo;
use Illuminate\Config\Repository as Config;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Публичная страница с реквизитами Исполнителя и каналом обращений.
 * Те же сведения указаны в пункте 1.1 оферты; страница нужна,
 * чтобы они были доступны и без чтения договора.
 */
#[Layout('components.layouts.guest')]
#[Title('Контакты и реквизиты')]
final class Contacts extends Component
{
    public function render(Config $config, Seo $seo): View
    {
        $canonicalUrl = route('contacts');
        $imageUrl = asset('images/seo-preview.png');
        $title = 'Контакты и реквизиты — ИИмба';
        $description = 'Контакты и реквизиты ИИмбы для вопросов о сервисе, оплате и использовании.';

        $seo->make(
            title: $title,
            description: $description,
            keywords: 'контакты ИИмбы, реквизиты ИИмбы',
            robots: 'index,follow',
            canonical: $canonicalUrl,
            og: new OgData(
                title: $title,
                description: $description,
                type: 'website',
                url: $canonicalUrl,
                siteName: $config->string('app.name'),
                locale: 'ru_RU',
                image: new SeoImageData(
                    url: $imageUrl,
                    mimeType: 'image/png',
                    width: 1200,
                    height: 630,
                    alt: 'ИИмба — нейросети для текста, изображений, видео и аудио',
                ),
                imageSecureUrl: str_starts_with(haystack: $imageUrl, needle: 'https://') ? $imageUrl : null,
            ),
            twitter: new TwitterData(
                card: 'summary_large_image',
                title: $title,
                description: $description,
                imageUrl: $imageUrl,
                imageAlt: 'ИИмба — нейросети для текста, изображений, видео и аудио',
            ),
        );

        return view('livewire.contacts');
    }
}
