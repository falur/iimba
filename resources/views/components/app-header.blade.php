@props(['miniApp' => false])

<header class="shrink-0 border-b border-zinc-200 dark:border-zinc-700 bg-white/90 dark:bg-zinc-900/90">
    <div class="mx-auto flex w-full max-w-[1600px] items-center justify-between flex-wrap gap-3 px-4 py-3">
        <a href="{{ route('app') }}" wire:navigate class="inline-flex shrink-0 items-center gap-2 text-xl font-extrabold tracking-tight text-indigo-600 dark:text-indigo-400">
            <img src="/favicon.svg?v=2" alt="" width="28" height="28" class="size-7 shrink-0">
            {{ config('app.name') }}
        </a>

        <x-generation-navigation :mini-app="$miniApp" />

        {{-- Единственный автоматический отступ строки шапки прижимает вправо
             всю правую группу разом. Второй `ml-auto` рядом поделил бы
             свободное место поровну и увёл кнопку установки на середину
             пустого промежутка вместо соседства с блоком аккаунта. --}}
        <div class="ml-auto flex min-w-0 items-center gap-3">
            @unless ($miniApp)
                <x-install-app-button />
            @endunless

            <div class="min-w-0">
                <livewire:app.account-header />
            </div>
        </div>
    </div>
</header>
