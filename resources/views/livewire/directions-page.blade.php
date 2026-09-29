@inject('seo', 'App\Support\Seo\Seo')
@php($seoData = $seo->data())
@php($homeUrl = route('home'))

<div class="space-y-8 py-6 sm:space-y-10 sm:py-10">
    <nav aria-label="Навигация по разделу" class="text-sm text-slate-500 dark:text-zinc-400">
        <a href="{{ route('home') }}" wire:navigate class="hover:text-indigo-600 dark:hover:text-indigo-400">Главная</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Возможности</span>
    </nav>

    <header class="relative overflow-hidden rounded-3xl bg-[#111a43] px-6 py-10 text-white shadow-xl shadow-indigo-950/15 sm:px-10 sm:py-12 lg:px-12">
        <div aria-hidden="true" class="pointer-events-none absolute -right-24 -top-28 size-80 rounded-full bg-indigo-500/35 blur-3xl"></div>
        <div aria-hidden="true" class="pointer-events-none absolute -bottom-36 left-1/4 size-72 rounded-full bg-fuchsia-500/20 blur-3xl"></div>

        <div class="relative grid items-center gap-10 md:grid-cols-[minmax(0,1.15fr)_minmax(250px,0.85fr)] md:gap-7">
            <div class="max-w-2xl space-y-6">
                <p class="inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-3 py-1 text-sm font-medium text-indigo-100">
                    <span class="size-2 rounded-full bg-emerald-300"></span>
                    Инструменты мультимедиа-студии
                </p>
                <h1 class="text-4xl font-semibold tracking-tight sm:text-6xl">Возможности</h1>
                <p class="max-w-xl text-lg leading-relaxed text-indigo-100/90">От первого вопроса до готового изображения, видео или звука. Выберите задачу и посмотрите, как устроен каждый инструмент.</p>
            </div>

            <div aria-hidden="true" class="hidden grid-cols-2 gap-3 text-sm font-medium md:grid">
                <div class="col-span-2 flex items-center gap-3 rounded-2xl border border-white/15 bg-white/10 p-4 backdrop-blur-sm">
                    <span class="flex size-10 items-center justify-center rounded-xl bg-indigo-400/20 text-indigo-100"><x-icon name="chat-bubble-left-right" class="size-5" /></span>
                    <span>Текст и идеи</span>
                </div>
                <div class="flex items-center gap-3 rounded-2xl border border-white/15 bg-white/10 p-4 backdrop-blur-sm"><x-icon name="photo" class="size-5 text-violet-200" /><span>Изображения</span></div>
                <div class="flex items-center gap-3 rounded-2xl border border-white/15 bg-white/10 p-4 backdrop-blur-sm"><x-icon name="film" class="size-5 text-rose-200" /><span>Видео</span></div>
                <div class="flex items-center gap-3 rounded-2xl border border-white/15 bg-white/10 p-4 backdrop-blur-sm"><x-icon name="musical-note" class="size-5 text-amber-200" /><span>Аудио</span></div>
                <div class="flex items-center gap-3 rounded-2xl border border-white/15 bg-white/10 p-4 backdrop-blur-sm"><x-icon name="pencil-square" class="size-5 text-cyan-200" /><span>Редактор</span></div>
            </div>
        </div>
    </header>

    <section aria-labelledby="directions-list" class="space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div class="space-y-2">
                <p class="text-xs font-semibold tracking-widest text-indigo-600 uppercase dark:text-indigo-400">Исследуйте ИИмбу</p>
                <h2 id="directions-list" class="text-3xl font-semibold tracking-tight text-slate-950 dark:text-zinc-100">Выберите направление</h2>
            </div>
            <p class="max-w-sm text-sm leading-6 text-slate-500 dark:text-zinc-400">Откройте описание, чтобы узнать о возможностях, ограничениях и стоимости.</p>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            @foreach ($directions as $direction)
                <a wire:key="direction-{{ $direction->kind }}" href="{{ route('tools.show', ['kind' => $direction->kind]) }}" wire:navigate @class([
                    'group flex min-h-56 flex-col rounded-3xl border border-slate-200/80 bg-white/90 p-6 shadow-sm transition duration-200 hover:-translate-y-1 hover:border-indigo-300 hover:shadow-xl hover:shadow-indigo-500/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-500 dark:border-zinc-700 dark:bg-zinc-900/70 dark:hover:border-indigo-500 sm:p-7 motion-reduce:transform-none motion-reduce:transition-none',
                    'md:col-span-2' => $direction->kind === 'image-editor',
                ])>
                    <div class="flex items-start justify-between gap-4">
                        <span @class([
                            'flex size-12 shrink-0 items-center justify-center rounded-2xl',
                            'bg-indigo-50 text-indigo-600 dark:bg-indigo-500/15 dark:text-indigo-300' => $direction->kind === 'chat',
                            'bg-violet-50 text-violet-600 dark:bg-violet-500/15 dark:text-violet-300' => $direction->kind === 'images',
                            'bg-rose-50 text-rose-600 dark:bg-rose-500/15 dark:text-rose-300' => $direction->kind === 'video',
                            'bg-amber-50 text-amber-600 dark:bg-amber-500/15 dark:text-amber-300' => $direction->kind === 'audio',
                            'bg-cyan-50 text-cyan-700 dark:bg-cyan-500/15 dark:text-cyan-300' => $direction->kind === 'image-editor',
                        ])><x-icon :name="$direction->icon" class="size-6" /></span>
                        <span class="text-xs font-semibold tracking-widest text-slate-400 dark:text-zinc-500">0{{ $loop->iteration }} / 05</span>
                    </div>
                    <div class="mt-6 max-w-2xl space-y-2">
                        <h3 class="text-xl font-semibold tracking-tight text-slate-950 group-hover:text-indigo-700 dark:text-zinc-100 dark:group-hover:text-indigo-300 sm:text-2xl">{{ $direction->title }}</h3>
                        <p class="leading-7 text-slate-600 dark:text-zinc-300">{{ $direction->summary }}</p>
                    </div>
                    <span class="mt-auto inline-flex items-center gap-2 pt-6 text-sm font-semibold text-indigo-700 dark:text-indigo-300">Узнать подробнее <x-icon name="arrow-right" class="size-4 transition-transform group-hover:translate-x-1 motion-reduce:transform-none" /></span>
                </a>
            @endforeach
        </div>
    </section>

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
                "item": {!! json_encode(value: $seoData->canonical, flags: JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
            }
        ]
    }
    </script>
</div>
