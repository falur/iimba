@inject('seo', 'App\Support\Seo\Seo')
@php($seoData = $seo->data())
@php($homeUrl = route('home'))
@php($toolsUrl = route('tools.index'))

<div class="space-y-10 py-6 sm:space-y-12 sm:py-10">
    <nav aria-label="Навигация по разделу" class="text-sm leading-6 text-slate-500 dark:text-slate-400">
        <a href="{{ route('home') }}" wire:navigate class="hover:text-indigo-600 dark:hover:text-indigo-400">Главная</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('tools.index') }}" wire:navigate class="hover:text-indigo-600 dark:hover:text-indigo-400">Возможности</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">{{ $direction->title }}</span>
    </nav>

    <header class="relative overflow-hidden rounded-3xl border border-indigo-100 bg-linear-to-br from-white via-indigo-50 to-violet-100/70 p-6 dark:border-indigo-400/20 dark:from-[#111a43] dark:via-[#151c42] dark:to-indigo-950 sm:p-10 lg:p-12">
        <div class="relative max-w-4xl space-y-6">
            <div class="flex items-center gap-3 text-sm font-semibold text-indigo-700 dark:text-indigo-200">
                <span class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-indigo-100 dark:bg-indigo-400/15"><x-icon :name="$direction->icon" class="size-6" /></span>
                <span>Возможности ИИмбы</span>
            </div>
            <h1 class="text-3xl leading-tight font-semibold tracking-tight text-slate-950 dark:text-white sm:text-4xl lg:text-5xl">{{ $direction->title }}</h1>
            <p class="max-w-3xl text-base leading-7 text-slate-600 dark:text-indigo-100/85 sm:text-lg sm:leading-8">{{ $direction->lead }}</p>
            <x-button :href="route($direction->ctaRoute)" text="Открыть инструмент" icon="arrow-right" position="right" round="xl" />
        </div>
    </header>

    <section aria-labelledby="direction-capabilities" class="grid gap-5 lg:grid-cols-2">
        <div class="rounded-3xl border border-slate-200 bg-white p-6 dark:border-slate-700/60 dark:bg-slate-900/70 sm:p-8">
            <h2 id="direction-capabilities" class="text-2xl font-semibold text-slate-950 dark:text-zinc-100">Что можно сделать</h2>
            <p class="mt-4 leading-7 text-slate-600 dark:text-zinc-300">{{ $direction->capability }}</p>
        </div>
        <div class="rounded-3xl border border-slate-200 bg-slate-100/70 p-6 dark:border-slate-700/60 dark:bg-slate-900/40 sm:p-8">
            <h2 class="text-2xl font-semibold text-slate-950 dark:text-zinc-100">Что учитывать</h2>
            <p class="mt-4 leading-7 text-slate-600 dark:text-zinc-300">{{ $direction->limitation }}</p>
        </div>
    </section>

    <section class="space-y-4 rounded-3xl border border-indigo-100 bg-indigo-50/70 p-6 dark:border-indigo-400/15 dark:bg-indigo-500/5 sm:p-8" aria-labelledby="direction-scenario">
        <h2 id="direction-scenario" class="text-2xl font-semibold tracking-tight text-slate-950 dark:text-zinc-100 sm:text-3xl">Пример задачи</h2>
        <p class="max-w-3xl leading-8 text-slate-600 dark:text-slate-300">{{ $direction->scenario }}</p>
    </section>

    <section aria-labelledby="direction-steps" class="space-y-6">
        <h2 id="direction-steps" class="text-2xl font-semibold tracking-tight text-slate-950 dark:text-zinc-100 sm:text-3xl">Как начать</h2>
        <ol class="grid gap-4 md:grid-cols-3">
            @foreach ([$direction->firstStep, $direction->secondStep, $direction->thirdStep] as $step)
                <li class="rounded-2xl border border-slate-200 bg-white p-6 leading-7 text-slate-600 dark:border-slate-700/60 dark:bg-slate-900/70 dark:text-slate-300">
                    <span class="mb-4 inline-flex rounded-lg bg-indigo-50 px-3 py-1 text-sm font-semibold text-indigo-700 dark:bg-indigo-400/10 dark:text-indigo-300">Шаг {{ $loop->iteration }}</span>
                    {{ $step }}
                </li>
            @endforeach
        </ol>
    </section>

    <section class="max-w-3xl space-y-4" aria-labelledby="direction-pricing">
        <h2 id="direction-pricing" class="text-2xl font-semibold tracking-tight text-slate-950 dark:text-zinc-100 sm:text-3xl">Как формируется стоимость</h2>
        <p class="leading-8 text-slate-600 dark:text-zinc-300">{{ $direction->pricing }}</p>
    </section>

    <section aria-labelledby="direction-faq" class="space-y-6">
        <h2 id="direction-faq" class="text-2xl font-semibold tracking-tight text-slate-950 dark:text-zinc-100 sm:text-3xl">Частые вопросы</h2>
        <div class="grid gap-4 md:grid-cols-2">
            <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-700/60 dark:bg-slate-900/70">
                <h3 class="font-semibold text-slate-950 dark:text-zinc-100">{{ $direction->firstQuestion }}</h3>
                <p class="mt-3 leading-7 text-slate-600 dark:text-zinc-300">{{ $direction->firstAnswer }}</p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-6 dark:border-slate-700/60 dark:bg-slate-900/70">
                <h3 class="font-semibold text-slate-950 dark:text-zinc-100">{{ $direction->secondQuestion }}</h3>
                <p class="mt-3 leading-7 text-slate-600 dark:text-zinc-300">{{ $direction->secondAnswer }}</p>
            </div>
        </div>
    </section>

    <section aria-labelledby="related-directions" class="space-y-5 border-t border-slate-200 pt-8 dark:border-slate-700/60">
        <h2 id="related-directions" class="text-2xl font-semibold text-slate-950 dark:text-zinc-100">Другие возможности</h2>
        <div class="grid gap-3 md:grid-cols-2">
            @foreach ($related as $item)
                <a href="{{ route('tools.show', ['kind' => $item->kind]) }}" wire:navigate class="group flex items-center gap-4 rounded-2xl border border-slate-200 bg-white p-5 transition-colors hover:border-indigo-300 hover:bg-indigo-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-500 dark:border-slate-700/60 dark:bg-slate-900/70 dark:hover:border-indigo-400/60 dark:hover:bg-indigo-950">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600 dark:bg-indigo-400/10 dark:text-indigo-300"><x-icon :name="$item->icon" class="size-5" /></span>
                    <span class="flex-1 text-sm leading-6 font-semibold text-slate-700 group-hover:text-indigo-700 dark:text-slate-200 dark:group-hover:text-white sm:text-base">{{ $item->title }}</span>
                    <x-icon name="arrow-right" class="size-4 shrink-0 text-slate-400 group-hover:text-indigo-600 dark:text-slate-500 dark:group-hover:text-indigo-300" />
                </a>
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
