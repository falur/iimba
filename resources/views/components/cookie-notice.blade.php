{{-- Плашка про файлы cookie. `raised` поднимает её над нижней панелью навигации,
     которая в кабинете на узком экране занимает низ окна. --}}
@props(['raised' => false])

<div
    x-data="iimbaCookieNotice()"
    x-show="! accepted"
    x-cloak
    role="region"
    aria-label="Использование файлов cookie"
    @class([
        'fixed inset-x-0 z-50 mx-auto w-full max-w-3xl px-4',
        'bottom-[calc(3.5rem+max(0.25rem,env(safe-area-inset-bottom)))] lg:bottom-4' => $raised,
        'bottom-4' => ! $raised,
    ])
>
    <div class="flex flex-col gap-3 rounded-2xl border border-zinc-200 bg-white/95 p-4 shadow-xl backdrop-blur-xl sm:flex-row sm:items-center sm:gap-4 dark:border-zinc-700 dark:bg-zinc-900/95">
        <p class="text-sm text-zinc-600 dark:text-zinc-400">
            Для улучшения работы сайта мы используем файлы cookie. Подробнее — в
            <a href="{{ route('legal.personal-data') }}" wire:navigate class="underline underline-offset-2 hover:no-underline">Политике обработки персональных данных</a>.
        </p>

        <x-button
            x-on:click="accept()"
            text="Принимаю"
            color="indigo"
            sm
            round="xl"
            class="shrink-0 sm:self-center"
        />
    </div>
</div>
