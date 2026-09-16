@props(['title' => null])

{{-- Макет раздела редактора: без шапки и подвала, чтобы холст занимал весь экран. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title ? $title.' — '.config('app.name') : config('app.name') }}</title>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        <x-theme-script />

        @fonts
        @vite(['resources/css/app.css', 'resources/js/editor.js'])
    </head>

    <body class="h-dvh overflow-hidden bg-zinc-900 font-sans text-zinc-100 antialiased">
        {{ $slot }}
    </body>
</html>
