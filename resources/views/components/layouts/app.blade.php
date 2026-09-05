@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title ? $title.' — '.config('app.name') : config('app.name') }}</title>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @fonts
        <tallstackui:setup />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>

    <body class="flex min-h-full flex-col bg-linear-to-br from-slate-50 via-indigo-50/50 to-white font-sans text-zinc-900 antialiased">
        <header class="border-b border-indigo-100 bg-white/80 backdrop-blur-xl">
            <div class="mx-auto flex w-full max-w-6xl items-center justify-between gap-4 px-4 py-4">
                <a href="{{ route('home') }}" class="text-xl font-extrabold tracking-tight text-indigo-600">
                    {{ config('app.name') }}
                </a>

                <div class="flex items-center gap-4">
                    <span class="hidden text-sm text-zinc-600 sm:inline">
                        {{ auth()->user()?->name ?? auth()->user()?->email }}
                    </span>

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <x-button type="submit" text="Выйти" icon="arrow-right-start-on-rectangle" flat color="zinc" sm />
                    </form>
                </div>
            </div>
        </header>

        <main class="mx-auto w-full max-w-6xl flex-1 px-4 py-12 sm:py-16">
            {{ $slot }}
        </main>

        <footer class="border-t border-zinc-200 px-4 py-6 text-center text-xs text-zinc-500">
            <a href="{{ route('legal.personal-data') }}" class="hover:text-zinc-900">Обработка персональных данных</a>
            <span class="mx-2">·</span>
            <a href="{{ route('legal.terms') }}" class="hover:text-zinc-900">Условия использования</a>
        </footer>

        <x-toast />
        <x-dialog />
    </body>
</html>
