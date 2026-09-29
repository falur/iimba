@props(['title' => null, 'wide' => false])

@php($landing = request()->routeIs('home', 'tools.*', 'articles.*', 'contacts', 'legal.*'))

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title ? $title.' — '.config('app.name') : config('app.name') }}</title>

        <link rel="icon" href="/favicon.ico?v=2" sizes="16x16 32x32 48x48">
        <link rel="icon" href="/favicon.svg?v=2" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png?v=2" sizes="180x180">

        {{-- Установка на устройство: манифест собирает не приложение, а веб-сервер
             отдаёт его файлом из `public`. Цвет строки состояния различает
             системные светлую и тёмную темы и совпадает с цветом шапки. --}}
        <link rel="manifest" href="/manifest.webmanifest">
        <meta name="theme-color" content="#ffffff" media="(prefers-color-scheme: light)">
        <meta name="theme-color" content="#18181b" media="(prefers-color-scheme: dark)">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-title" content="ИИмба">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">

        {{-- Отпечаток сборки фронтенда. Его несёт адрес регистрации service worker:
             сам файл `sw.js` от выката к выкату не меняется, браузер его
             не перечитывает, и закэшированный экран «Нет соединения» навсегда
             остался бы со ссылками на файлы прошлой сборки. --}}
        <meta name="build-version" content="{{ \Illuminate\Support\Facades\Vite::manifestHash() }}">

        <x-theme-script />

        @unless ($landing)
            @fonts
        @endunless
        @vite(['resources/css/app.css', $landing ? 'resources/js/public.js' : 'resources/js/app.js'])
    </head>

    <body x-data="iimbaTheme()" @class([
        'relative isolate flex min-h-full flex-col font-sans text-zinc-900 antialiased dark:text-zinc-100',
        'bg-slate-50 dark:bg-[#080b1a]' => $landing,
        'bg-linear-to-br from-slate-50 via-indigo-50/50 to-white dark:from-zinc-950 dark:via-zinc-900 dark:to-zinc-900' => ! $landing,
    ])>
        <x-yandex-metrika />

        <main @class(['flex flex-1 justify-center px-4 py-6 sm:py-10', 'items-start' => $landing, 'items-center' => ! $landing])>
            <div @class([
                'w-full',
                'max-w-md' => ! $wide && ! $landing,
                'max-w-3xl' => $wide && ! $landing,
                'max-w-6xl' => $landing,
            ])>
                <header class="mb-6 grid grid-cols-[auto_1fr] items-center gap-x-3 gap-y-4 lg:flex lg:justify-between">
                    <a href="{{ route('home') }}" @if ($landing) wire:navigate @endif class="inline-flex shrink-0 items-center gap-2 text-xl font-extrabold tracking-tight text-indigo-600 dark:text-indigo-400">
                        <img src="/favicon.svg?v=2" alt="" width="28" height="28" class="size-7 shrink-0">
                        <span class="max-[360px]:sr-only">{{ config('app.name') }}</span>
                    </a>
                    @if (request()->routeIs('home', 'tools.*', 'articles.*', 'contacts', 'legal.*'))
                        <nav aria-label="Основная навигация" class="order-3 col-span-2 flex items-center justify-between gap-1 rounded-2xl bg-white/50 p-1 dark:bg-white/5 lg:order-none lg:bg-transparent lg:p-0 lg:dark:bg-transparent">
                            @foreach (['home' => 'Главная', 'tools.index' => 'Возможности', 'articles.index' => 'Записки', 'contacts' => 'Контакты'] as $page => $label)
                                @php($current = request()->routeIs($page) || ($page === 'tools.index' && request()->routeIs('tools.show')) || ($page === 'articles.index' && request()->routeIs('articles.show')))
                                <a href="{{ route($page) }}" wire:navigate @if ($current) aria-current="page" @endif @class([
                                    'rounded-xl px-1 py-2.5 text-center text-xs font-medium transition-colors focus-visible:outline-2 focus-visible:outline-indigo-500 min-[400px]:px-2 sm:px-3 sm:text-sm',
                                    'bg-indigo-500/10 text-indigo-700 dark:text-indigo-300' => $current,
                                    'text-slate-600 hover:bg-white/40 hover:text-indigo-600 dark:text-zinc-300 dark:hover:bg-white/10 dark:hover:text-white' => ! $current,
                                ])>{{ $label }}</a>
                            @endforeach
                        </nav>
                        <div class="flex items-center justify-end gap-2">
                            <x-button :href="route(auth()->check() ? 'app' : 'login')" :text="auth()->check() ? 'В кабинет' : 'Войти'" sm round="xl" class="h-9! min-h-0! shrink-0 whitespace-nowrap border-0! bg-linear-to-br! from-indigo-500! to-violet-600! px-3! py-0! font-semibold text-white! shadow-none! ring-0! focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-400 dark:text-white!" />
                            <x-theme-control />
                        </div>
                    @else
                        <div class="justify-self-end"><x-theme-control /></div>
                    @endif
                </header>

                @if ($landing)
                    @if (request()->routeIs('home'))
                        <x-landing-background />
                    @endif
                    {{ $slot }}
                @else
                    <x-card round="2xl" bordered shadowless paddingless>
                        <div class="p-6 sm:p-9">{{ $slot }}</div>
                    </x-card>
                @endif
            </div>
        </main>

        <footer class="px-4 pb-8 text-center text-xs text-zinc-500 dark:text-zinc-400">
            <a href="{{ route('contacts') }}" @if ($landing) wire:navigate @endif class="hover:text-zinc-900 dark:hover:text-zinc-100">Контакты</a>
            <span class="mx-2">·</span>
            <a href="{{ route('legal.personal-data') }}" @if ($landing) wire:navigate @endif class="hover:text-zinc-900 dark:hover:text-zinc-100">Обработка персональных данных</a>
            <span class="mx-2">·</span>
            <a href="{{ route('legal.terms') }}" @if ($landing) wire:navigate @endif class="hover:text-zinc-900 dark:hover:text-zinc-100">Условия использования</a>
        </footer>

        <x-cookie-notice />

        @unless ($landing)
            <x-toast />
            <x-dialog />
        @endunless
    </body>
</html>
