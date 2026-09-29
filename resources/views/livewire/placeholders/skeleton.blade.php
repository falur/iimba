{{--
    Общая заглушка отложенных страниц: приходит первым ответом на месте
    содержимого и сменяется настоящей страницей догрузкой. Скелетон один
    на всё приложение, поэтому разделы он не изображает — он занимает
    область содержимого целиком, чтобы при замене страница не прыгала.
--}}
@php
    app(\App\Support\Seo\Seo::class)->make(
        title: 'Кабинет — ИИмба',
        description: 'Личный кабинет ИИмбы.',
        keywords: 'кабинет ИИмбы',
        robots: 'noindex,follow',
        canonical: null,
        og: null,
        twitter: null,
    );
@endphp
<div role="status" aria-label="Страница загружается" @class([
    'flex h-full min-h-[70vh] w-full animate-pulse flex-col gap-6',
    'px-4 py-6 sm:px-6 lg:px-8 lg:py-8' => request()->routeIs('chats.*'),
])>
    <div class="flex items-center gap-4">
        <x-skeleton-block class="size-11 shrink-0 rounded-2xl" />
        <div class="flex min-w-0 flex-1 flex-col gap-2">
            <x-skeleton-block class="h-6 w-56 max-w-full" />
            <x-skeleton-block class="h-4 w-80 max-w-full" />
        </div>
    </div>

    <div class="grid min-h-0 flex-1 gap-6 lg:grid-cols-[360px_minmax(0,1fr)]">
        <div class="flex min-h-0 flex-col gap-4 rounded-3xl border border-zinc-200/80 p-5 dark:border-zinc-800">
            <x-skeleton-block class="h-10 w-full" />
            <x-skeleton-block class="h-10 w-full" />
            <x-skeleton-block class="h-4 w-2/3" />
            <x-skeleton-block class="min-h-32 flex-1 rounded-2xl" />
        </div>

        <div class="flex min-h-0 flex-col gap-4 rounded-3xl border border-zinc-200/80 p-5 dark:border-zinc-800">
            <x-skeleton-block class="h-4 w-1/2" />
            <x-skeleton-block class="h-4 w-1/3" />
            <x-skeleton-block class="min-h-48 flex-1 rounded-2xl" />
        </div>
    </div>
</div>
