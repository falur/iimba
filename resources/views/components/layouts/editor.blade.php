@props(['title' => null])

{{-- Макет редактора изображений: ни шапки, ни подвала — холст занимает весь экран
     и на компьютере, и на телефоне. Компоненты TallStackUI страница не использует:
     интерфейс редактора приходит собранным пакетом со своими стилями. --}}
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
        @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/js/image-editor.ts'])
    </head>

    <body x-data="iimbaTheme()" class="h-dvh overflow-hidden bg-zinc-100 font-sans text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100">
        {{ $slot }}
    </body>
</html>
