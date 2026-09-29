<?php

declare(strict_types=1);

namespace App\Livewire\Legal;

use App\Data\Seo\OgData;
use App\Data\Seo\SeoImageData;
use App\Data\Seo\TwitterData;
use App\Support\Seo\Seo;
use Illuminate\Config\Repository as Config;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.guest', ['wide' => true])]
#[Title('Политика в отношении обработки персональных данных')]
final class PersonalData extends Component
{
    public function render(Config $config, Seo $seo): View
    {
        $canonicalUrl = route('legal.personal-data');
        $imageUrl = asset('images/seo-preview.png');
        $title = 'Политика обработки персональных данных — ИИмба';
        $description = 'Условия обработки и защиты персональных данных пользователей ИИмбы.';

        $seo->make(
            title: $title,
            description: $description,
            keywords: 'обработка персональных данных ИИмбы',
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

        return view('livewire.legal.personal-data');
    }
}
