@props(['title' => null])

@php($chatWorkspace = request()->routeIs('chats.*'))
@php($imageWorkspace = request()->routeIs('images.*'))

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

    <body x-data="iimbaTheme()" @class(['flex flex-col font-sans text-zinc-900 dark:text-zinc-100 antialiased', 'h-dvh overflow-hidden bg-white dark:bg-zinc-900' => $chatWorkspace, 'min-h-full bg-linear-to-br from-slate-50 dark:from-zinc-950 via-indigo-50/50 dark:via-zinc-900 to-white dark:to-zinc-900' => ! $chatWorkspace])>
        <header class="shrink-0 border-b border-zinc-200 dark:border-zinc-700 bg-white/90 dark:bg-zinc-900/90 backdrop-blur-xl">
            <div class="mx-auto flex w-full max-w-[1600px] items-center justify-between flex-wrap gap-3 px-4 py-3">
                <a href="{{ route('home') }}" class="text-xl font-extrabold tracking-tight text-indigo-600 dark:text-indigo-400">
                    {{ config('app.name') }}
                </a>

                <div class="order-2 ml-auto sm:order-3 sm:ml-0"><x-theme-control /></div>

                <div class="order-3 flex w-full min-w-0 items-center justify-between gap-2 sm:order-2 sm:ml-auto sm:w-auto sm:gap-4">
                    <livewire:app.account-header />

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <x-button class="dark:text-zinc-300! dark:[&_svg]:text-zinc-300! dark:hover:bg-zinc-800!" type="submit" text="Выйти" icon="arrow-right-start-on-rectangle" flat color="zinc" sm />
                    </form>
                </div>
            </div>
        </header>

        <main @class(['mx-auto w-full flex-1', 'min-h-0 max-w-[1600px]' => $chatWorkspace, 'max-w-6xl px-4 py-12 sm:py-16' => ! $chatWorkspace && ! $imageWorkspace, 'max-w-[1536px] px-4 py-6 sm:px-6 lg:px-8 lg:py-8' => $imageWorkspace])>
            {{ $slot }}
        </main>

        @unless ($chatWorkspace)
        <footer class="border-t border-zinc-200 dark:border-zinc-700 px-4 py-6 text-center text-xs text-zinc-500 dark:text-zinc-400">
            <a href="{{ route('legal.personal-data') }}" class="hover:text-zinc-900 dark:hover:text-zinc-100">Обработка персональных данных</a>
            <span class="mx-2">·</span>
            <a href="{{ route('legal.terms') }}" class="hover:text-zinc-900 dark:hover:text-zinc-100">Условия использования</a>
        </footer>
        @endunless

        <x-toast />
        <x-dialog />
    </body>
</html>
