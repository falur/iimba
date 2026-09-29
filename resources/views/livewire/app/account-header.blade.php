<div class="relative flex min-w-0 items-center gap-1 sm:gap-2 lg:gap-4" wire:poll.30s.visible x-data="{ ...window.iimbaTopUp($wire), menuOpen: false }" x-on:iimba:open-top-up.window="openTopUp()" x-on:keydown.escape.stop="menuOpen = false; $refs.menuButton.focus()" x-on:click.outside="menuOpen = false">
    <a href="{{ route('transactions') }}" wire:navigate aria-label="Баланс и история транзакций" class="inline-flex h-9 shrink-0 items-center rounded-xl bg-indigo-50 px-2 text-xs sm:px-3 sm:text-sm font-semibold text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300">
        <span class="hidden lg:inline">Баланс: </span>{{ \App\Support\Money::format($balance) }}
    </a>

    <x-button x-on:click="openTopUp()" aria-label="Пополнить баланс" title="Пополнить баланс" icon="plus" color="indigo" sm class="h-9! min-h-9! shrink-0 gap-1! rounded-xl! px-2! py-0! text-xs! font-semibold! sm:px-3! sm:text-sm!"><span>Пополнить</span></x-button>

    <x-button x-ref="menuButton" x-on:click="menuOpen = !menuOpen" x-bind:aria-expanded="menuOpen" aria-controls="account-menu" aria-label="Меню аккаунта" :title="$name" flat color="indigo" round class="size-9! shrink-0 p-0!">
        <x-avatar color="indigo" sm class="size-9! border-indigo-300! dark:border-indigo-400/60! bg-indigo-100! dark:bg-indigo-500/20! [&_span]:text-indigo-700! dark:[&_span]:text-indigo-300!" aria-hidden="true">{{ collect(preg_split(pattern: '/\s+/u', subject: trim($name), flags: PREG_SPLIT_NO_EMPTY))->take(2)->map(fn (string $part): string => mb_strtoupper(mb_substr(string: $part, start: 0, length: 1)))->implode('') }}</x-avatar>
    </x-button>

    <div id="account-menu" x-cloak x-bind:class="menuOpen ? 'flex' : 'hidden'" class="absolute top-full right-0 z-50 mt-2 w-60 flex-col gap-0 rounded-2xl border border-zinc-200 bg-white p-2 shadow-xl dark:border-zinc-700 dark:bg-zinc-900">
        <a href="{{ route('app') }}" wire:navigate class="rounded-lg px-2 py-1.5 text-sm font-medium text-zinc-600 hover:bg-indigo-50 hover:text-indigo-600 dark:hover:bg-zinc-800 dark:text-zinc-300 dark:hover:text-indigo-300">Личный кабинет</a>
        <a href="{{ route('profile.edit') }}" wire:navigate title="Мой профиль" class="min-w-0 truncate rounded-lg px-2 py-1.5 text-sm font-medium text-zinc-600 hover:bg-indigo-50 hover:text-indigo-600 dark:hover:bg-zinc-800 dark:text-zinc-300 dark:hover:text-indigo-300">{{ $name }}</a>
        <div class="mt-1 flex items-center justify-between gap-3 border-t border-zinc-100 px-2 py-1 dark:border-zinc-700">
            <span class="text-sm text-zinc-500 dark:text-zinc-400">Тема</span>
            <x-theme-control />
        </div>
        <div class="mt-1 flex flex-col border-t border-zinc-100 pt-1 dark:border-zinc-700">
            <a href="{{ route('legal.personal-data') }}" wire:navigate class="rounded-lg px-2 py-1.5 text-sm text-zinc-600 hover:bg-indigo-50 hover:text-indigo-600 dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-indigo-300">Обработка персональных данных</a>
            <a href="{{ route('legal.terms') }}" wire:navigate class="rounded-lg px-2 py-1.5 text-sm text-zinc-600 hover:bg-indigo-50 hover:text-indigo-600 dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-indigo-300">Условия использования</a>
        </div>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <x-button class="w-full justify-start! rounded-lg! px-2! py-1.5! dark:text-zinc-300! dark:[&_svg]:text-zinc-300! dark:hover:bg-zinc-800!" type="submit" text="Выйти" icon="arrow-right-start-on-rectangle" flat color="zinc" sm />
        </form>
    </div>

    <x-modal wire="showTopUp" title="Пополнить баланс" center="md">
        <div class="space-y-4">
            <x-input invalidate x-bind:aria-invalid="$wire.$errors.has('amount')" wire:model="amount" label="Сумма" type="text" inputmode="numeric" pattern="[0-9]+" hint="Минимальная сумма пополнения — {{ number_format(num: intdiv(num1: $minimumTopUp + 99, num2: 100), decimals: 0, decimal_separator: ',', thousands_separator: ' ') }} ₽" />

            <x-error property="amount" />

            @if ($quickAmounts !== [])
                <div class="flex flex-wrap gap-2">
                    @foreach ($quickAmounts as $quickAmount)
                        <x-button wire:key="quick-{{ $quickAmount }}" x-on:click="useQuickAmount('{{ intdiv($quickAmount, 100) }}')" :text="number_format(num: intdiv(num1: $quickAmount, num2: 100), decimals: 0, decimal_separator: ',', thousands_separator: ' ').' ₽'" flat color="indigo" sm />
                    @endforeach
                </div>
            @endif

            <p class="text-sm text-slate-500 dark:text-zinc-400">Сейчас доступно: {{ \App\Support\Money::format($balance) }}</p>

            <p class="text-xs leading-relaxed text-slate-500 dark:text-zinc-400">
                Кассовый чек придёт на адрес почты вашей учётной записи. Оплата проходит на странице ЮKassa.
            </p>
        </div>

        <x-slot:footer>
            <div class="flex justify-end gap-2">
                <x-button class="dark:text-zinc-300! dark:[&_svg]:text-zinc-300! dark:hover:bg-zinc-800!" x-on:click="closeTopUp()" text="Отмена" flat color="zinc" />
                <x-button wire:click="startTopUp" loading="startTopUp" class="whitespace-nowrap">
                    <span wire:loading.inline-flex.remove wire:target="startTopUp" class="inline-flex items-center gap-2">
                        <x-icon name="credit-card" class="size-5 shrink-0" />
                        Перейти к оплате
                    </span>
                    <span wire:loading wire:target="startTopUp">Переходим…</span>
                </x-button>
            </div>
        </x-slot:footer>
    </x-modal>
</div>
