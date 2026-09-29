<?php

declare(strict_types=1);

namespace App\Livewire\Article;

use App\Data\Seo\OgData;
use App\Data\Seo\SeoImageData;
use App\Data\Seo\TwitterData;
use App\Models\Article;
use App\Support\Seo\Seo;
use Illuminate\Config\Repository as Config;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Публичный перечень записок. Показывает только опубликованные и по убыванию
 * даты публикации: черновик — состояние владельца, читателю его не видно.
 */
#[Layout('components.layouts.guest', ['wide' => true])]
#[Title('Записки')]
final class Articles extends Component
{
    /** Сколько карточек на странице перечня. */
    public const int PER_PAGE = 12;

    #[Locked]
    public int $page = 1;

    public function mount(Request $request): void
    {
        $this->page = (int) ($request->query('page') ?? 1);
    }

    public function render(Config $config, Request $request, Seo $seo): View
    {
        $articles = Article::query()
            ->whereNotNull('published_at')
            ->with('media')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(perPage: self::PER_PAGE, page: $this->page)
            ->withQueryString();

        abort_if(boolean: $this->page > 1 && $articles->isEmpty(), code: 404);

        $trackingParameters = array_filter(
            array: array_keys($request->query()),
            callback: static fn (string|int $key): bool => is_string($key)
                && (str_starts_with(haystack: $key, needle: 'utm_')
                    || in_array(needle: $key, haystack: ['gclid', 'yclid', 'fbclid', 'ysclid'], strict: true)),
        );
        $canonicalUrl = $request->fullUrlWithoutQuery($trackingParameters);
        $imageUrl = asset('images/seo-preview.png');
        $title = 'Записки — ИИмба';
        $description = 'Публикации ИИмбы о нейросетях, возможностях сервиса и практических сценариях.';

        $seo->make(
            title: $title,
            description: $description,
            keywords: 'записки ИИмбы, нейросети',
            robots: $articles->isNotEmpty() ? 'index,follow' : 'noindex,follow',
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

        return view(view: 'livewire.article.articles', data: [
            'articles' => $articles,
        ]);
    }
}
