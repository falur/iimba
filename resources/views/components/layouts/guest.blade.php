@props(['title' => null, 'wide' => false])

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
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <tallstackui:setup />
    </head>

    <body class="flex min-h-full flex-col bg-zinc-50 font-sans text-zinc-900 antialiased">
        <main class="flex flex-1 items-center justify-center px-4 py-10">
            <div @class([
                'w-full rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm sm:p-8',
                'max-w-md' => ! $wide,
                'max-w-3xl' => $wide,
            ])>
                <a href="{{ route('home') }}" class="mb-6 block text-lg font-semibold text-zinc-900">
                    {{ config('app.name') }}
                </a>

                {{ $slot }}
            </div>
        </main>

        <footer class="px-4 pb-8 text-center text-xs text-zinc-500">
            <a href="{{ route('legal.personal-data') }}" class="hover:text-zinc-900">Обработка персональных данных</a>
            <span class="mx-2">·</span>
            <a href="{{ route('legal.terms') }}" class="hover:text-zinc-900">Условия использования</a>
        </footer>

        <x-toast />
        <x-dialog />
    </body>
</html>
