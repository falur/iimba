@props(['title' => null, 'wide' => false])

@php($landing = request()->routeIs('home'))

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

        <x-theme-script />

        @fonts
        <tallstackui:setup />
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>

    <body x-data="iimbaTheme()" class="flex min-h-full flex-col bg-linear-to-br from-slate-50 dark:from-zinc-950 via-indigo-50/50 dark:via-zinc-900 to-white dark:to-zinc-900 font-sans text-zinc-900 dark:text-zinc-100 antialiased">
        <main class="flex flex-1 items-center justify-center px-4 py-10">
            <div @class([
                'w-full',
                'max-w-md' => ! $wide && ! $landing,
                'max-w-3xl' => $wide,
                'max-w-6xl' => $landing,
            ])>
                <div class="mb-6 flex items-center justify-between gap-4">
                <a href="{{ route('home') }}" class="block text-xl font-extrabold tracking-tight text-indigo-600 dark:text-indigo-400">
                    {{ config('app.name') }}
                </a>
                <x-theme-control />
                </div>

                @if ($landing)
                    {{ $slot }}
                @else
                    <x-card round="2xl" bordered shadowless paddingless>
                        <div class="p-6 sm:p-9">{{ $slot }}</div>
                    </x-card>
                @endif
            </div>
        </main>

        <footer class="px-4 pb-8 text-center text-xs text-zinc-500 dark:text-zinc-400">
            <a href="{{ route('legal.personal-data') }}" class="hover:text-zinc-900 dark:hover:text-zinc-100">Обработка персональных данных</a>
            <span class="mx-2">·</span>
            <a href="{{ route('legal.terms') }}" class="hover:text-zinc-900 dark:hover:text-zinc-100">Условия использования</a>
        </footer>

        <x-toast />
        <x-dialog />
    </body>
</html>
