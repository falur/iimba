<div class="relative flex min-w-0 items-center gap-2 lg:gap-4" wire:poll.30s.visible x-data="{ menuOpen: false }" x-on:keydown.escape.stop="menuOpen = false; $refs.menuButton.focus()" x-on:click.outside="menuOpen = false">
    <a href="{{ route('transactions') }}" wire:navigate aria-label="Баланс и история транзакций" class="shrink-0 rounded-xl bg-indigo-50 px-3 py-2 text-sm font-semibold text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300">
        <span class="hidden lg:inline">Баланс: </span>{{ \App\Support\Money::format($balance) }}
    </a>

    <x-button x-ref="menuButton" x-on:click="menuOpen = !menuOpen" x-bind:aria-expanded="menuOpen" aria-controls="account-menu" text="Меню" icon="bars-3" flat color="zinc" sm class="min-h-10 lg:hidden dark:text-zinc-300!" />

    <div id="account-menu" x-cloak x-bind:class="menuOpen ? 'flex' : 'hidden'" class="absolute top-full right-0 z-50 mt-3 w-64 flex-col gap-4 rounded-2xl border border-zinc-200 bg-white p-4 shadow-xl lg:static lg:mt-0 lg:flex lg:w-auto lg:flex-row lg:items-center lg:rounded-none lg:border-0 lg:bg-transparent lg:p-0 lg:shadow-none dark:border-zinc-700 dark:bg-zinc-900 lg:dark:bg-transparent">
        <a href="{{ route('app') }}" wire:navigate class="rounded-lg py-2 text-sm font-medium text-zinc-600 hover:text-indigo-600 lg:hidden dark:text-zinc-300 dark:hover:text-indigo-300">Личный кабинет</a>
        <a href="{{ route('profile.edit') }}" wire:navigate title="Мой профиль" class="min-w-0 truncate rounded-lg py-2 text-sm font-medium text-zinc-600 hover:text-indigo-600 lg:max-w-48 dark:text-zinc-300 dark:hover:text-indigo-300">{{ $name }}</a>
        <div class="flex items-center justify-between gap-3 border-t border-zinc-100 pt-3 lg:order-3 lg:border-0 lg:pt-0 dark:border-zinc-700">
            <span class="text-sm text-zinc-500 lg:hidden dark:text-zinc-400">Тема</span>
            <x-theme-control />
        </div>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <x-button class="dark:text-zinc-300! dark:[&_svg]:text-zinc-300! dark:hover:bg-zinc-800!" type="submit" text="Выйти" icon="arrow-right-start-on-rectangle" flat color="zinc" sm />
        </form>
    </div>
</div>
