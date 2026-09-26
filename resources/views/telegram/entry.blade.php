<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="robots" content="noindex">

        <title>{{ config('app.name') }}</title>

        <link rel="icon" href="/favicon.ico?v=2" sizes="16x16 32x32 48x48">
        <link rel="icon" href="/favicon.svg?v=2" type="image/svg+xml">

        {{-- Тот же отпечаток сборки, что и в раскладках: сборка `app.js` ниже
             регистрирует service worker и на этой странице, а без отпечатка
             адрес регистрации остался бы безверсионным, и вход из бота
             переставлял бы worker с версионного адреса на безверсионный. --}}
        <meta name="build-version" content="{{ \Illuminate\Support\Facades\Vite::manifestHash() }}">

        <x-theme-script />

        {{-- Мост Telegram обязан приходить с домена Telegram: собрать его в свою
             сборку нельзя. Данные запуска доступны только через него. --}}
        <script src="https://telegram.org/js/telegram-web-app.js"></script>

        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>

    <body class="flex min-h-dvh flex-col items-center justify-center bg-slate-50 px-4 font-sans text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100">
        <div
            x-data="iimbaTelegramEntry({ enterUrl: '{{ route('telegram.enter') }}', siteUrl: '{{ route('home') }}' })"
            class="flex w-full max-w-sm flex-col items-center gap-4 text-center"
        >
            <img src="/favicon.svg?v=2" alt="" width="56" height="56" class="size-14">

            <template x-if="! failed">
                <p class="text-sm text-zinc-500 dark:text-zinc-400">Открываем кабинет…</p>
            </template>

            <template x-if="failed">
                <div class="flex flex-col items-center gap-3">
                    <p class="text-sm text-zinc-700 dark:text-zinc-200">
                        Войти не удалось. Откройте приложение из бота заново.
                    </p>
                    <a
                        :href="siteUrl"
                        target="_blank"
                        rel="noopener"
                        class="text-sm font-medium text-indigo-600 hover:underline dark:text-indigo-400"
                    >Перейти на сайт</a>
                </div>
            </template>
        </div>

        {{-- Alpine приезжает в браузер вместе со скриптом Livewire, а сам Livewire
             подставляет его только страницам, где отрисован хотя бы один его
             компонент. Здесь компонентов нет, поэтому скрипт подключается явно:
             без него разметка `x-data` осталась бы неразвёрнутой, и вход
             не начался бы вовсе. --}}
        @livewireScripts
    </body>
</html>
