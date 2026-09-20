@props(['title' => null])

{{-- Общая шапка сайта остаётся над редактором; холст занимает оставшуюся высоту. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title ? $title.' — '.config('app.name') : config('app.name') }}</title>

        <link rel="icon" href="/favicon.ico?v=2" sizes="16x16 32x32 48x48">
        <link rel="icon" href="/favicon.svg?v=2" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png?v=2" sizes="180x180">

        <x-theme-script />

        @fonts
        @vite(['resources/js/image-editor.ts', 'resources/css/app.css', 'resources/js/app.js'])
    </head>

    <body x-data="iimbaTheme()" class="flex h-dvh flex-col overflow-hidden pb-[calc(3rem+max(0.25rem,env(safe-area-inset-bottom))+1px)] lg:pb-0 bg-zinc-100 font-sans text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100">
        <x-app-header />

        <main class="min-h-0 w-full flex-1">
            {{ $slot }}
        </main>

        <x-toast />
        <x-dialog />
    </body>
</html>
