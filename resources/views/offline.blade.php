{{-- Экран, которым service worker отвечает на открытие страницы без сети.
     Страница статическая и без Livewire: его обновления офлайн всё равно
     не дойдут. Знак нарисован разметкой, а не картинкой из `public`: без сети
     доступно только то, что уже лежит в кэше браузера. Ссылок на маршруты
     приложения здесь нет — обязательный для них `wire:navigate` на странице
     без Livewire не работает, а без сети ссылка привела бы на этот же экран. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">

        <title>Нет соединения — {{ config('app.name') }}</title>

        <link rel="icon" href="/favicon.ico?v=2" sizes="16x16 32x32 48x48">
        <link rel="icon" href="/favicon.svg?v=2" type="image/svg+xml">

        {{-- Тот же отпечаток сборки, что и в раскладках: копия этой страницы живёт
             в кэше service worker, и её разметка обязана называть ту сборку,
             с которой её туда положили. --}}
        <meta name="build-version" content="{{ \Illuminate\Support\Facades\Vite::manifestHash() }}">

        <x-theme-script />

        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>

    <body class="flex min-h-dvh flex-col items-center justify-center bg-slate-50 px-4 font-sans text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100">
        <div class="flex w-full max-w-md flex-col items-center gap-6 rounded-2xl border border-zinc-200 bg-white/95 p-8 text-center shadow-xl dark:border-zinc-700 dark:bg-zinc-900/95">
            <svg width="64" height="64" viewBox="0 0 64 64" class="size-16 shrink-0" aria-hidden="true">
                <defs>
                    <linearGradient id="iimba-offline" x1="0" y1="0" x2="64" y2="64" gradientUnits="userSpaceOnUse">
                        <stop stop-color="#4f46e5" />
                        <stop offset="1" stop-color="#7c3aed" />
                    </linearGradient>
                </defs>
                <rect width="64" height="64" rx="16" fill="url(#iimba-offline)" />
                <path d="M16 21v22l16-22v22l16-22v22" fill="none" stroke="#fff" stroke-width="6" stroke-linecap="round" stroke-linejoin="round" />
            </svg>

            <div class="flex flex-col gap-2">
                <h1 class="text-xl font-extrabold tracking-tight">Нет соединения</h1>

                <p class="text-sm text-zinc-600 dark:text-zinc-400">
                    Устройство не подключено к сети. Страница откроется, как только связь восстановится.
                </p>
            </div>

            {{-- Перезагрузка задана обычным обработчиком браузера, а не Alpine:
                 Alpine приезжает со скриптом Livewire, которого на этой странице
                 нет. --}}
            <x-button
                onclick="location.reload()"
                text="Повторить попытку"
                color="indigo"
                round="xl"
            />
        </div>
    </body>
</html>
