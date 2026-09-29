@inject('seo', 'App\Support\Seo\Seo')
@php($seoData = $seo->data())
@php($homeUrl = route('home'))
@php($articlesUrl = route('articles.index'))
@php($contactsUrl = route('contacts'))

<div class="space-y-8 py-6 sm:py-10">
    <div class="mx-auto w-full max-w-3xl space-y-5">
        <nav aria-label="Навигация по разделу" class="text-sm text-slate-500 dark:text-zinc-400">
            <a href="{{ route('home') }}" wire:navigate class="hover:text-indigo-600 dark:hover:text-indigo-400">Главная</a>
            <span aria-hidden="true"> / </span>
            <a href="{{ route('articles.index') }}" wire:navigate class="hover:text-indigo-600 dark:hover:text-indigo-400">Записки</a>
            <span aria-hidden="true"> / </span>
            <span aria-current="page">{{ $article->title }}</span>
        </nav>
        <x-badge text="Записка" color="indigo" light round />
        <h1 class="text-3xl font-semibold tracking-tight text-slate-950 dark:text-zinc-100 sm:text-5xl">{{ $article->title }}</h1>
        <p class="text-sm font-medium text-slate-500 dark:text-zinc-400">{{ $article->published_at?->translatedFormat('j F Y') }}</p>
        @if ($article->updated_at !== null && $article->published_at !== null && $article->updated_at->greaterThan($article->published_at))
            <p class="text-sm text-slate-500 dark:text-zinc-400">Обновлено {{ $article->updated_at->translatedFormat('j F Y') }}</p>
        @endif
        <p class="text-sm text-slate-600 dark:text-zinc-300">Автор: <a href="{{ route('contacts') }}" wire:navigate class="font-medium text-indigo-600 hover:underline dark:text-indigo-400">ИИмба</a></p>
    </div>

    <article class="mx-auto w-full max-w-3xl overflow-hidden rounded-3xl border border-white/70 bg-white/65 shadow-xl shadow-indigo-950/5 backdrop-blur-2xl dark:border-white/20 dark:bg-slate-950/45">
        <div class="p-6 text-[15px] leading-7 wrap-anywhere text-slate-700 dark:text-zinc-300 sm:p-9 [&_p]:my-4 [&_p:first-child]:mt-0 [&_h1]:mt-8 [&_h1]:text-2xl [&_h1]:font-semibold [&_h1]:text-slate-950 dark:[&_h1]:text-zinc-100 [&_h2]:mt-8 [&_h2]:text-xl [&_h2]:font-semibold [&_h2]:text-slate-950 dark:[&_h2]:text-zinc-100 [&_h3]:mt-6 [&_h3]:text-lg [&_h3]:font-semibold [&_h3]:text-slate-950 dark:[&_h3]:text-zinc-100 [&_ul]:my-4 [&_ul]:list-disc [&_ul]:pl-6 [&_ol]:my-4 [&_ol]:list-decimal [&_ol]:pl-6 [&_li]:my-1 [&_blockquote]:my-4 [&_blockquote]:border-l-2 [&_blockquote]:border-indigo-200 dark:[&_blockquote]:border-indigo-700 [&_blockquote]:pl-4 [&_blockquote]:text-slate-500 dark:[&_blockquote]:text-zinc-400 [&_pre]:my-4 [&_pre]:overflow-x-auto [&_pre]:rounded-xl [&_pre]:bg-slate-950 [&_pre]:p-4 [&_pre]:text-slate-100 [&_code]:font-mono [&_code]:text-[13px] [&_a]:text-indigo-600 dark:[&_a]:text-indigo-400 [&_a]:underline [&_a]:underline-offset-2 [&_img]:my-6 [&_img]:mx-auto [&_img]:h-auto [&_img]:max-w-full [&_img]:rounded-2xl [&_table]:my-4 [&_table]:block [&_table]:overflow-x-auto [&_th]:border [&_th]:border-zinc-200 dark:[&_th]:border-zinc-700 [&_th]:bg-slate-50 dark:[&_th]:bg-zinc-950 [&_th]:px-3 [&_th]:py-1 [&_td]:border [&_td]:border-zinc-200 dark:[&_td]:border-zinc-700 [&_td]:px-3 [&_td]:py-1 [&_hr]:my-6 [&_hr]:border-zinc-200 dark:[&_hr]:border-zinc-700">
            {!! $this->body !!}
        </div>
    </article>

    <div class="mx-auto w-full max-w-3xl">
        <a href="{{ route('articles.index') }}" wire:navigate
           class="inline-flex items-center gap-2 rounded-xl px-3 py-2 text-sm font-medium text-slate-600 transition-colors hover:bg-white/40 hover:text-indigo-600 focus-visible:outline-2 focus-visible:outline-indigo-500 dark:text-zinc-300 dark:hover:bg-white/10 dark:hover:text-white">
            <x-icon name="arrow-left" class="size-4" />
            Все записки
        </a>
    </div>
    <script type="application/ld+json" data-seo-schema>
    {
        "@@context": "https://schema.org",
        "@type": "BlogPosting",
        "@id": {!! json_encode(value: $seoData->canonical.'#article', flags: JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!},
        "mainEntityOfPage": {!! json_encode(value: $seoData->canonical, flags: JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!},
        "headline": {!! json_encode(value: $article->title, flags: JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!},
        "description": {!! json_encode(value: $seoData->description, flags: JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!},
        "image": {!! json_encode(value: $seoData->og->image->url, flags: JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!},
        "datePublished": {!! json_encode(value: $article->published_at?->toIso8601String(), flags: JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!},
        "dateModified": {!! json_encode(value: $article->updated_at?->toIso8601String(), flags: JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!},
        "author": {
            "@type": "Organization",
            "name": "ИИмба",
            "url": {!! json_encode(value: $contactsUrl, flags: JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
        },
        "publisher": {
            "@type": "Organization",
            "name": "ИИмба",
            "url": {!! json_encode(value: $homeUrl, flags: JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
        }
    }
    </script>
    <script type="application/ld+json" data-seo-schema>
    {
        "@@context": "https://schema.org",
        "@type": "BreadcrumbList",
        "itemListElement": [
            {
                "@type": "ListItem",
                "position": 1,
                "name": "Главная",
                "item": {!! json_encode(value: $homeUrl, flags: JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
            },
            {
                "@type": "ListItem",
                "position": 2,
                "name": "Записки",
                "item": {!! json_encode(value: $articlesUrl, flags: JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
            },
            {
                "@type": "ListItem",
                "position": 3,
                "name": {!! json_encode(value: $article->title, flags: JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!},
                "item": {!! json_encode(value: $seoData->canonical, flags: JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
            }
        ]
    }
    </script>
</div>
