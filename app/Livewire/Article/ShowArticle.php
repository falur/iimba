<?php

declare(strict_types=1);

namespace App\Livewire\Article;

use App\Models\Article;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Страница записки. Черновик и неизвестный адрес отвечают 404: до публикации
 * записка существует только для владельца.
 */
#[Layout('components.layouts.guest', ['wide' => true])]
final class ShowArticle extends Component
{
    public Article $article;

    public function mount(Article $article): void
    {
        abort_unless(boolean: $article->isPublished(), code: 404);

        $this->article = $article;
    }

    /**
     * Полный текст, собранный из разметки. Сырой HTML вырезается: разметку
     * вводит владелец, но она хранится текстом и приходит в том числе из MCP,
     * поэтому вырезание закрывает подстановку сценария в корне.
     */
    #[Computed]
    public function body(): string
    {
        $html = Str::markdown(string: $this->article->body, options: [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);

        $html = preg_replace(pattern: '/<h1>(.*?)<\/h1>/s', replacement: '<h2>$1</h2>', subject: $html) ?? $html;

        if (! str_contains(haystack: $html, needle: '<img')) {
            return $html;
        }

        foreach ($this->article->bodyImages() as $media) {
            if (! $media->hasGeneratedConversion(Article::ARTICLE_MOBILE_CONVERSION)) {
                continue;
            }

            $largeUrl = $media->hasGeneratedConversion(Article::ARTICLE_CONVERSION)
                ? $media->getUrl(Article::ARTICLE_CONVERSION)
                : $media->getUrl();
            $mobileUrl = $media->getUrl(Article::ARTICLE_MOBILE_CONVERSION);
            $source = 'src="'.e($largeUrl).'"';
            $width = $media->getCustomProperty('width');
            $height = $media->getCustomProperty('height');
            $hasDimensions = is_int($width) && $width > 0 && is_int($height) && $height > 0;
            $mobileWidth = $hasDimensions
                ? max(1, (int) round($width * min(1, Article::ARTICLE_MOBILE_MAX_SIDE / max($width, $height))))
                : Article::ARTICLE_MOBILE_MAX_SIDE;
            $largeWidth = $hasDimensions
                ? max(1, (int) round($width * min(1, Article::ARTICLE_MAX_SIDE / max($width, $height))))
                : Article::ARTICLE_MAX_SIDE;
            $responsive = $source.' srcset="'.e($mobileUrl).' '.$mobileWidth.'w, '.e($largeUrl).' '.$largeWidth.'w" sizes="(max-width: 768px) calc(100vw - 82px), 704px"';

            if ($hasDimensions) {
                $responsive .= ' width="'.$width.'" height="'.$height.'"';
            }

            $html = str_replace(search: $source, replace: $responsive, subject: $html);
        }

        $firstImage = true;

        return preg_replace_callback(
            pattern: '/<img\b[^>]*>/i',
            callback: static function (array $matches) use (&$firstImage): string {
                $priority = $firstImage ? ' fetchpriority="high"' : ' loading="lazy"';
                $firstImage = false;

                $selfClosing = str_ends_with(haystack: $matches[0], needle: '/>');
                $tag = rtrim(string: substr(string: $matches[0], offset: 0, length: $selfClosing ? -2 : -1));

                return $tag.$priority.($selfClosing ? ' />' : '>');
            },
            subject: $html,
        ) ?? $html;
    }

    /**
     * Заголовок вкладки — заголовок самой записки: это опубликованный
     * владельцем текст, и правило про статический `#[Title]` его не касается
     * (см. «Логи и приватность» в `docs/rules.md`).
     */
    public function render(): View
    {
        return view('livewire.article.show-article')->title($this->article->title);
    }
}
