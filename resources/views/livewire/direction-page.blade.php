@inject('seo', 'App\Support\Seo\Seo')
@php($seoData = $seo->data())
@php($homeUrl = route('home'))
@php($toolsUrl = route('tools.index'))

<div class="space-y-12 py-6 sm:space-y-16 sm:py-10">
    <nav aria-label="Навигация по разделу" class="text-sm text-slate-500 dark:text-zinc-400">
        <a href="{{ route('home') }}" wire:navigate class="hover:text-indigo-600 dark:hover:text-indigo-400">Главная</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('tools.index') }}" wire:navigate class="hover:text-indigo-600 dark:hover:text-indigo-400">Возможности</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">{{ $direction->title }}</span>
    </nav>

    <header class="max-w-4xl space-y-6">
        <x-badge text="Возможности ИИмбы" color="indigo" light round />
        <h1 class="text-4xl font-semibold tracking-tight text-slate-950 dark:text-zinc-100 sm:text-6xl">{{ $direction->title }}</h1>
        <p class="max-w-3xl text-lg leading-relaxed text-slate-600 dark:text-zinc-300">{{ $direction->lead }}</p>
        <a href="{{ route($direction->ctaRoute) }}" class="inline-flex min-h-11 items-center rounded-xl bg-indigo-600 px-5 py-3 font-semibold text-white hover:bg-indigo-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-500 dark:bg-indigo-500 dark:hover:bg-indigo-400">Открыть инструмент</a>
    </header>

    <section aria-labelledby="direction-capabilities" class="grid gap-5 lg:grid-cols-2">
        <div class="rounded-3xl border border-indigo-100 bg-white/80 p-6 dark:border-zinc-700 dark:bg-zinc-900/60 sm:p-8">
            <h2 id="direction-capabilities" class="text-2xl font-semibold text-slate-950 dark:text-zinc-100">Что можно сделать</h2>
            <p class="mt-4 leading-7 text-slate-600 dark:text-zinc-300">{{ $direction->capability }}</p>
        </div>
        <div class="rounded-3xl border border-indigo-100 bg-white/80 p-6 dark:border-zinc-700 dark:bg-zinc-900/60 sm:p-8">
            <h2 class="text-2xl font-semibold text-slate-950 dark:text-zinc-100">Что учитывать</h2>
            <p class="mt-4 leading-7 text-slate-600 dark:text-zinc-300">{{ $direction->limitation }}</p>
        </div>
    </section>

    <section class="max-w-3xl space-y-4" aria-labelledby="direction-scenario">
        <h2 id="direction-scenario" class="text-3xl font-semibold text-slate-950 dark:text-zinc-100">Пример задачи</h2>
        <p class="leading-8 text-slate-600 dark:text-zinc-300">{{ $direction->scenario }}</p>
    </section>

    <section aria-labelledby="direction-steps" class="space-y-6">
        <h2 id="direction-steps" class="text-3xl font-semibold text-slate-950 dark:text-zinc-100">Как начать</h2>
        <ol class="grid gap-4 md:grid-cols-3">
            @foreach ([$direction->firstStep, $direction->secondStep, $direction->thirdStep] as $step)
                <li class="rounded-2xl border border-indigo-100 bg-white/80 p-6 leading-7 text-slate-600 dark:border-zinc-700 dark:bg-zinc-900/60 dark:text-zinc-300">
                    <span class="mb-3 block text-sm font-semibold text-indigo-600 dark:text-indigo-400">Шаг {{ $loop->iteration }}</span>
                    {{ $step }}
                </li>
            @endforeach
        </ol>
    </section>

    <section class="max-w-3xl space-y-4" aria-labelledby="direction-pricing">
        <h2 id="direction-pricing" class="text-3xl font-semibold text-slate-950 dark:text-zinc-100">Как формируется стоимость</h2>
        <p class="leading-8 text-slate-600 dark:text-zinc-300">{{ $direction->pricing }}</p>
    </section>

    <section aria-labelledby="direction-faq" class="space-y-6">
        <h2 id="direction-faq" class="text-3xl font-semibold text-slate-950 dark:text-zinc-100">Частые вопросы</h2>
        <div class="grid gap-4 md:grid-cols-2">
            <div class="rounded-2xl border border-indigo-100 bg-white/80 p-6 dark:border-zinc-700 dark:bg-zinc-900/60">
                <h3 class="font-semibold text-slate-950 dark:text-zinc-100">{{ $direction->firstQuestion }}</h3>
                <p class="mt-3 leading-7 text-slate-600 dark:text-zinc-300">{{ $direction->firstAnswer }}</p>
            </div>
            <div class="rounded-2xl border border-indigo-100 bg-white/80 p-6 dark:border-zinc-700 dark:bg-zinc-900/60">
                <h3 class="font-semibold text-slate-950 dark:text-zinc-100">{{ $direction->secondQuestion }}</h3>
                <p class="mt-3 leading-7 text-slate-600 dark:text-zinc-300">{{ $direction->secondAnswer }}</p>
            </div>
        </div>
    </section>

    <section aria-labelledby="related-directions" class="space-y-5 border-t border-indigo-100 pt-8 dark:border-zinc-700">
        <h2 id="related-directions" class="text-2xl font-semibold text-slate-950 dark:text-zinc-100">Другие возможности</h2>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($related as $item)
                <a href="{{ route('tools.show', ['kind' => $item->kind]) }}" wire:navigate class="rounded-xl border border-indigo-100 bg-white/70 p-4 font-medium text-indigo-700 hover:border-indigo-300 hover:bg-white focus-visible:outline-2 focus-visible:outline-indigo-500 dark:border-zinc-700 dark:bg-zinc-900/60 dark:text-indigo-300 dark:hover:border-indigo-500">{{ $item->title }}</a>
            @endforeach
        </div>
    </section>
    <script type="application/ld+json" data-seo-schema>
    {
        "@@context": "https://schema.org",
        "@graph": [
            {
                "@type": "WebPage",
                "@id": {!! json_encode(value: $seoData->canonical.'#webpage', flags: JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!},
                "url": {!! json_encode(value: $seoData->canonical, flags: JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!},
                "name": {!! json_encode(value: $direction->title, flags: JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!},
                "description": {!! json_encode(value: $seoData->description, flags: JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
            },
            {
                "@type": "Service",
                "@id": {!! json_encode(value: $seoData->canonical.'#service', flags: JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!},
                "name": {!! json_encode(value: $direction->title, flags: JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!},
                "description": {!! json_encode(value: $seoData->description, flags: JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!},
                "provider": {
                    "@type": "Organization",
                    "name": "ИИмба"
                }
            }
        ]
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
                "name": "Возможности",
                "item": {!! json_encode(value: $toolsUrl, flags: JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
            },
            {
                "@type": "ListItem",
                "position": 3,
                "name": {!! json_encode(value: $direction->title, flags: JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!},
                "item": {!! json_encode(value: $seoData->canonical, flags: JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
            }
        ]
    }
    </script>
</div>
