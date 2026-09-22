@props(['title' => null])

@php($chatWorkspace = request()->routeIs('chats.*'))
@php($mediaWorkspace = request()->routeIs('images.*', 'videos.*'))
{{-- Сеанс встроенного приложения Telegram: та же раскладка кабинета с четырьмя
     отличиями — мост Telegram, отступы от безопасной области его окна, без
     подвала с юридическими ссылками и уведомления о файлах cookie, место
     которых занимает разметка самого Telegram, и без кнопки установки:
     приложением человеку служит сам Telegram. --}}
@php($miniApp = session()->get(\App\Support\MiniAppSession::FLAG_KEY) === true)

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

        @if ($miniApp)
            {{-- Мост обязан приходить с домена Telegram: собрать его в свою сборку
                 нельзя. `data-navigate-once` оставляет его на месте при переходах
                 `wire:navigate` — иначе каждый переход выполнял бы его заново. --}}
            <script src="https://telegram.org/js/telegram-web-app.js" data-navigate-once></script>
        @endif

        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>

    <body x-data="iimbaTheme()" @class([
        'flex flex-col font-sans lg:pb-0 text-zinc-900 dark:text-zinc-100 antialiased',
        'pb-[calc(3rem+max(0.25rem,env(safe-area-inset-bottom))+1px)]' => ! $miniApp,
        'pb-[calc(3rem+max(0.25rem,var(--tg-safe-area-inset-bottom,0px))+1px)] pt-[var(--tg-content-safe-area-inset-top,0px)]' => $miniApp,
        'h-dvh overflow-hidden bg-white dark:bg-zinc-900' => $chatWorkspace,
        'min-h-dvh bg-slate-50 dark:bg-zinc-950' => ! $chatWorkspace,
    ])>
        <x-yandex-metrika />

        <header class="shrink-0 border-b border-zinc-200 dark:border-zinc-700 bg-white/90 dark:bg-zinc-900/90">
            <div class="mx-auto flex w-full max-w-[1600px] items-center justify-between flex-wrap gap-3 px-4 py-3">
                <a href="{{ route('app') }}" wire:navigate class="inline-flex shrink-0 items-center gap-2 text-xl font-extrabold tracking-tight text-indigo-600 dark:text-indigo-400">
                    <img src="/favicon.svg?v=2" alt="" width="28" height="28" class="size-7 shrink-0">
                    {{ config('app.name') }}
                </a>

                <x-generation-navigation :mini-app="$miniApp" />

                {{-- Единственный автоматический отступ строки шапки прижимает вправо
                     всю правую группу разом. Второй `ml-auto` рядом поделил бы
                     свободное место поровну и увёл кнопку установки на середину
                     пустого промежутка вместо соседства с блоком аккаунта. --}}
                <div class="ml-auto flex min-w-0 items-center gap-3">
                    @unless ($miniApp)
                        <x-install-app-button />
                    @endunless

                    <div class="min-w-0">
                        <livewire:app.account-header />
                    </div>
                </div>
            </div>
        </header>

        <main @class(['mx-auto w-full flex-1', 'min-h-0 max-w-[1600px]' => $chatWorkspace, 'max-w-6xl px-4 py-12 sm:py-16' => ! $chatWorkspace && ! $mediaWorkspace, 'max-w-[1536px] px-4 py-6 sm:px-6 lg:px-8 lg:py-8' => $mediaWorkspace])>
            {{ $slot }}
        </main>

        @unless ($chatWorkspace || $miniApp)
        <footer class="border-t border-zinc-200 dark:border-zinc-700 px-4 py-6 text-center text-xs text-zinc-500 dark:text-zinc-400">
            <a href="{{ route('prices') }}" wire:navigate class="hover:text-zinc-900 dark:hover:text-zinc-100">Цены</a>
            <span class="mx-2">·</span>
            <a href="{{ route('contacts') }}" wire:navigate class="hover:text-zinc-900 dark:hover:text-zinc-100">Контакты</a>
            <span class="mx-2">·</span>
            <a href="{{ route('legal.personal-data') }}" wire:navigate class="hover:text-zinc-900 dark:hover:text-zinc-100">Обработка персональных данных</a>
            <span class="mx-2">·</span>
            <a href="{{ route('legal.terms') }}" wire:navigate class="hover:text-zinc-900 dark:hover:text-zinc-100">Условия использования</a>
        </footer>
        @endunless

        @unless ($miniApp)
            <x-cookie-notice raised />
        @endunless

        <x-toast />
        <x-dialog />
    </body>
</html>
