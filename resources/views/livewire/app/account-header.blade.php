<div class="flex min-w-0 items-center gap-2 sm:gap-4" wire:poll.30s.visible>
    <a href="{{ route('transactions') }}" wire:navigate aria-label="Баланс и история транзакций" class="shrink-0 rounded-xl bg-indigo-50 px-3 py-2 text-sm font-semibold text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300">
        <span class="hidden sm:inline">Баланс: </span>{{ \App\Support\Money::format($balance) }}
    </a>
    <a href="{{ route('profile.edit') }}" wire:navigate title="Мой профиль" class="max-w-24 truncate rounded-lg text-sm font-medium text-zinc-600 hover:text-indigo-600 sm:max-w-48 dark:text-zinc-300 dark:hover:text-indigo-300">{{ $name }}</a>
</div>
