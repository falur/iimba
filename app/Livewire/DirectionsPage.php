<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Data\Seo\OgData;
use App\Data\Seo\SeoImageData;
use App\Data\Seo\TwitterData;
use App\Support\Seo\DirectionContent;
use App\Support\Seo\Seo;
use Illuminate\Config\Repository as Config;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.guest')]
final class DirectionsPage extends Component
{
    public function render(DirectionContent $directionContent, Config $config, Seo $seo): View
    {
        $canonicalUrl = route('tools.index');
        $imageUrl = asset('images/seo-preview.png');
        $title = 'Возможности ИИмбы — ИИмба';
        $description = 'Инструменты мультимедиа-студии ИИмба: чаты с нейросетью, генерация изображений, видео и аудио, редактор изображений.';

        $seo->make(
            title: $title,
            description: $description,
            keywords: 'возможности ИИмбы, чат с нейросетью, генерация изображений, генерация видео, генерация аудио',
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

        return view(view: 'livewire.directions-page', data: ['directions' => $directionContent->all()])->title('Возможности');
    }
}
