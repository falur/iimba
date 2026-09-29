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
final class DirectionPage extends Component
{
    public string $kind;

    public function mount(string $kind, DirectionContent $directionContent): void
    {
        $directionContent->for($kind);
        $this->kind = $kind;
    }

    public function render(DirectionContent $directionContent, Config $config, Seo $seo): View
    {
        $direction = $directionContent->for($this->kind);

        $related = [];

        foreach ($directionContent->all() as $item) {
            if ($item->kind !== $this->kind) {
                $related[] = $item;
            }
        }

        $canonicalUrl = route(name: 'tools.show', parameters: ['kind' => $direction->kind]);
        $imageUrl = asset('images/seo-preview.png');
        $title = $direction->title.' — '.$config->string('app.name');

        $seo->make(
            title: $title,
            description: $direction->seoDescription,
            keywords: $direction->seoKeywords,
            robots: 'index,follow',
            canonical: $canonicalUrl,
            og: new OgData(
                title: $title,
                description: $direction->seoDescription,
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
                description: $direction->seoDescription,
                imageUrl: $imageUrl,
                imageAlt: 'ИИмба — нейросети для текста, изображений, видео и аудио',
            ),
        );

        return view(view: 'livewire.direction-page', data: [
            'direction' => $direction,
            'related' => $related,
        ])->title($direction->title);
    }
}
