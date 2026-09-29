<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Data\Seo\OgData;
use App\Data\Seo\SeoImageData;
use App\Data\Seo\TwitterData;
use App\Models\Article;
use App\Support\Seo\Seo;
use Illuminate\Config\Repository as Config;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.guest')]
#[Title('Мультимедиа-студия с нейросетями')]
final class Home extends Component
{
    public function render(Config $config, Seo $seo): View
    {
        $canonicalUrl = route('home').'/';
        $imageUrl = asset('images/seo-preview.png');
        $title = 'Мультимедиа-студия с нейросетями — ИИмба';
        $description = 'ИИмба — мультимедиа-студия: тексты, генерация изображений, видео и аудио, редактор изображений. Оплата чатов и генераций в рублях.';

        $seo->make(
            title: $title,
            description: $description,
            keywords: 'мультимедиа-студия, нейросети онлайн, редактор изображений, генерация изображений, генерация видео, генерация аудио',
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

        $latestArticles = Article::query()
            ->whereNotNull('published_at')
            ->with('media')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit(3)
            ->get();

        return view(view: 'livewire.home', data: ['latestArticles' => $latestArticles]);
    }
}
