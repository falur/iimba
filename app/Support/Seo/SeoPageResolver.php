<?php

declare(strict_types=1);

namespace App\Support\Seo;

use App\Data\Seo\SeoPageData;
use App\Models\Article;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;

final class SeoPageResolver
{
    public function __construct(private readonly DirectionContent $directionContent) {}

    public function resolve(Request $request, int $status): SeoPageData
    {
        $origin = rtrim(string: Config::string('app.url'), characters: '/');
        $homeUrl = $origin.'/';
        $imageUrl = $origin.'/images/seo-preview.png';
        $routeName = $request->route()?->getName();

        if ($status >= 400) {
            return $this->page(title: 'Страница недоступна',
                description: 'Запрошенная страница ИИмбы недоступна.',
                keywords: 'страница недоступна',
                url: $homeUrl,
                imageUrl: $imageUrl,
                indexable: false);
        }

        $canonicalUrl = $this->canonicalUrl(request: $request, origin: $origin);
        $indexable = $this->indexingEnabled(request: $request, origin: $origin);

        if ($routeName === 'tools.show') {
            $direction = $this->directionContent->for((string) $request->route('kind'));

            return $this->page(title: $direction->title,
                description: $direction->seoDescription,
                keywords: $direction->seoKeywords,
                url: $canonicalUrl,
                imageUrl: $imageUrl,
                indexable: $indexable,
                public: true);
        }

        return match ($routeName) {
            'home' => $this->page(title: 'Мультимедиа-студия с нейросетями',
                description: 'ИИмба — мультимедиа-студия: тексты, генерация изображений, видео и аудио, редактор изображений. Оплата чатов и генераций в рублях.',
                keywords: 'мультимедиа-студия, нейросети онлайн, редактор изображений, генерация изображений, генерация видео, генерация аудио',
                url: $canonicalUrl,
                imageUrl: $imageUrl,
                indexable: $indexable,
                public: true),
            'tools.index' => $this->page(title: 'Возможности ИИмбы',
                description: 'Инструменты мультимедиа-студии ИИмба: чаты с нейросетью, генерация изображений, видео и аудио, редактор изображений.',
                keywords: 'возможности ИИмбы, чат с нейросетью, генерация изображений, генерация видео, генерация аудио',
                url: $canonicalUrl,
                imageUrl: $imageUrl,
                indexable: $indexable,
                public: true),
            'contacts' => $this->page(title: 'Контакты и реквизиты',
                description: 'Контакты и реквизиты ИИмбы для вопросов о сервисе, оплате и использовании.',
                keywords: 'контакты ИИмбы, реквизиты ИИмбы',
                url: $canonicalUrl,
                imageUrl: $imageUrl,
                indexable: $indexable,
                public: true),
            'legal.personal-data' => $this->page(title: 'Политика обработки персональных данных',
                description: 'Условия обработки и защиты персональных данных пользователей ИИмбы.',
                keywords: 'обработка персональных данных ИИмбы',
                url: $canonicalUrl,
                imageUrl: $imageUrl,
                indexable: $indexable,
                public: true),
            'legal.terms' => $this->page(title: 'Условия использования',
                description: 'Условия использования сервиса ИИмба и порядок оказания услуг.',
                keywords: 'условия использования ИИмбы',
                url: $canonicalUrl,
                imageUrl: $imageUrl,
                indexable: $indexable,
                public: true),
            'articles.index' => $this->page(title: 'Записки',
                description: 'Публикации ИИмбы о нейросетях, возможностях сервиса и практических сценариях.',
                keywords: 'записки ИИмбы, нейросети',
                url: $canonicalUrl,
                imageUrl: $imageUrl,
                indexable: $indexable && Article::query()->whereNotNull('published_at')->exists(),
                public: true),
            'articles.show' => $this->articlePage(request: $request, canonicalUrl: $canonicalUrl,
                imageUrl: $imageUrl, indexable: $indexable),
            'login' => $this->page(title: 'Вход',
                description: 'Вход в ИИмбу по коду из письма.',
                keywords: 'вход в ИИмбу',
                url: $homeUrl,
                imageUrl: $imageUrl,
                indexable: false),
            'profile', 'profile.edit' => $this->page(title: 'Профиль',
                description: 'Настройки профиля ИИмбы.',
                keywords: 'профиль ИИмбы',
                url: $homeUrl,
                imageUrl: $imageUrl,
                indexable: false),
            'app' => $this->page(title: 'Кабинет',
                description: 'Личный кабинет ИИмбы.',
                keywords: 'кабинет ИИмбы',
                url: $homeUrl,
                imageUrl: $imageUrl,
                indexable: false),
            'chats.index', 'chats.show' => $this->page(title: 'Чаты',
                description: 'Чаты с языковыми моделями в кабинете ИИмбы.',
                keywords: 'чаты ИИмбы',
                url: $homeUrl,
                imageUrl: $imageUrl,
                indexable: false),
            'images.index', 'images.show' => $this->page(title: 'Изображения',
                description: 'Создание изображений в кабинете ИИмбы.',
                keywords: 'изображения ИИмбы',
                url: $homeUrl,
                imageUrl: $imageUrl,
                indexable: false),
            'videos.index', 'videos.show' => $this->page(title: 'Видео',
                description: 'Создание видео в кабинете ИИмбы.',
                keywords: 'видео ИИмбы',
                url: $homeUrl,
                imageUrl: $imageUrl,
                indexable: false),
            'audio.index', 'audio.show' => $this->page(title: 'Аудио',
                description: 'Работа со звуком в кабинете ИИмбы.',
                keywords: 'аудио ИИмбы',
                url: $homeUrl,
                imageUrl: $imageUrl,
                indexable: false),
            'transactions' => $this->page(title: 'История транзакций',
                description: 'Операции с балансом в кабинете ИИмбы.',
                keywords: 'транзакции ИИмбы',
                url: $homeUrl,
                imageUrl: $imageUrl,
                indexable: false),
            'image-editor' => $this->page(title: 'Редактор изображений',
                description: 'Редактор изображений в кабинете ИИмбы.',
                keywords: 'редактор изображений ИИмбы',
                url: $homeUrl,
                imageUrl: $imageUrl,
                indexable: false),
            'offline' => $this->page(title: 'Нет соединения',
                description: 'Страница ИИмбы временно недоступна без сети.',
                keywords: 'нет соединения ИИмба',
                url: $homeUrl,
                imageUrl: $imageUrl,
                indexable: false),
            'telegram.entry' => $this->page(title: 'Вход через Telegram',
                description: 'Открытие кабинета ИИмбы в Telegram.',
                keywords: 'ИИмба в Telegram',
                url: $homeUrl,
                imageUrl: $imageUrl,
                indexable: false),
            default => $this->page(title: $this->serviceTitle($request),
                description: 'Служебная страница ИИмбы.',
                keywords: 'служебная страница ИИмбы',
                url: $homeUrl,
                imageUrl: $imageUrl,
                indexable: false),
        };
    }

    public function isKnownRoute(?string $routeName): bool
    {
        if ($routeName === null) {
            return false;
        }

        return in_array(needle: $routeName, haystack: [
            'home', 'tools.index', 'tools.show', 'contacts', 'legal.personal-data', 'legal.terms', 'articles.index',
            'articles.show', 'login', 'profile', 'profile.edit', 'app', 'chats.index',
            'chats.show', 'images.index', 'images.show', 'videos.index', 'videos.show',
            'audio.index', 'audio.show', 'transactions', 'image-editor', 'offline',
            'telegram.entry',
        ], strict: true) || str_starts_with(haystack: $routeName, needle: 'filament.admin.')
            || str_starts_with(haystack: $routeName, needle: 'horizon.');
    }

    private function articlePage(Request $request, string $canonicalUrl, string $imageUrl, bool $indexable): SeoPageData
    {
        $article = $request->route('article');

        if (! $article instanceof Article || ! $article->isPublished()) {
            return $this->page(title: 'Страница недоступна',
                description: 'Запрошенная страница ИИмбы недоступна.',
                keywords: 'страница недоступна',
                url: $canonicalUrl,
                imageUrl: $imageUrl,
                indexable: false);
        }

        $preview = $article->previewImage();
        $articleImageUrl = $preview !== null && $preview->hasGeneratedConversion(Article::SEO_CONVERSION)
            ? $preview->getUrl(Article::SEO_CONVERSION) : $imageUrl;

        return $this->page(title: $article->seo_title ?? $article->title,
            description: $article->seo_description ?? $article->preview_text,
            keywords: $article->seo_keywords ?? $article->title,
            url: $canonicalUrl,
            imageUrl: $articleImageUrl,
            imageAlt: $articleImageUrl === $imageUrl ? null : $article->title,
            indexable: $indexable,
            public: true,
            type: 'article',
            publishedTime: $article->published_at?->toIso8601String(),
            modifiedTime: $article->updated_at?->toIso8601String());
    }

    private function canonicalUrl(Request $request, string $origin): string
    {
        $path = $request->path();
        $url = $origin.($path === '/' ? '/' : '/'.ltrim(string: $path, characters: '/'));

        if ($request->routeIs('articles.index')) {
            $page = $request->query('page');

            if (is_string($page) && ctype_digit($page) && (int) $page > 1) {
                return $url.'?page='.$page;
            }
        }

        return $url;
    }

    private function indexingEnabled(Request $request, string $origin): bool
    {
        $originHost = parse_url(url: $origin, component: PHP_URL_HOST);

        return config('app.env') === 'production'
            && config('seo.indexing_enabled') === true
            && is_string($originHost)
            && $request->getHost() === $originHost;
    }

    public function indexingEnabledFor(Request $request): bool
    {
        return $this->indexingEnabled(
            request: $request,
            origin: rtrim(string: Config::string('app.url'), characters: '/'),
        );
    }

    private function serviceTitle(Request $request): string
    {
        return match (true) {
            $request->is('admin', 'admin/*') => 'Административная часть',
            $request->is('horizon', 'horizon/*') => 'Панель очередей',
            default => 'Страница',
        };
    }

    private function page(
        string $title,
        string $description,
        string $keywords,
        string $url,
        string $imageUrl,
        bool $indexable,
        bool $public = false,
        string $type = 'website',
        ?string $publishedTime = null,
        ?string $modifiedTime = null,
        ?string $imageAlt = null,
    ): SeoPageData {
        $siteName = Config::string('app.name');
        $fullTitle = mb_stripos(haystack: $title, needle: $siteName) !== false
            ? $title : $title.' — '.$siteName;
        $phrases = [];

        foreach (explode(separator: ',', string: $keywords) as $phrase) {
            $normalized = Str::squish($phrase);

            if ($normalized !== '' && ! in_array(needle: mb_strtolower($normalized),
                haystack: array_map(callback: mb_strtolower(...), array: $phrases), strict: true)) {
                $phrases[] = $normalized;
            }
        }

        return new SeoPageData(
            title: $fullTitle,
            description: Str::squish(strip_tags($description)),
            keywords: implode(separator: ', ', array: $phrases),
            robots: $indexable ? 'index,follow' : 'noindex,follow',
            canonicalUrl: $public ? $url : null,
            pageUrl: $public ? $url : rtrim(string: Config::string('app.url'), characters: '/').'/',
            type: $type,
            imageUrl: $imageUrl,
            imageAlt: $imageAlt ?? 'ИИмба — нейросети для текста, изображений, видео и аудио',
            publishedTime: $publishedTime,
            modifiedTime: $modifiedTime,
        );
    }
}
