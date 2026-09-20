<div class="mx-auto max-w-xl space-y-6">
    <x-button class="dark:text-zinc-300! dark:[&_svg]:text-zinc-300! dark:hover:bg-zinc-800!" :href="route('app')" wire:navigate text="Личный кабинет" icon="arrow-left" flat color="zinc" />
    <div>
        <h1 class="text-3xl font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">Мой профиль</h1>
        <p class="mt-3 text-sm text-zinc-600 dark:text-zinc-400">Как к вам обращаться в сервисе.</p>
    </div>
    <x-card round="2xl" bordered>
        <form wire:submit="save" class="space-y-6">
            <x-input wire:model="name" label="Имя" autocomplete="name" maxlength="255" required />
            <x-input :value="$email" label="Электронная почта" readonly hint="Адрес для входа. Изменить его может только администратор." />
            @if ($saved)
                <div role="status"><x-alert text="Изменения сохранены" color="green" light /></div>
            @endif
            <x-button type="submit" text="Сохранить изменения" loading="save" />
        </form>
    </x-card>

    @if ($telegramEnabled)
        <x-card round="2xl" bordered>
            <div class="space-y-4">
                <h2 class="text-lg font-semibold text-zinc-900 dark:text-zinc-100">Telegram</h2>

                @if ($telegramAccount)
                    <div class="space-y-1 text-sm">
                        <p class="text-zinc-900 dark:text-zinc-100">{{ $telegramAccount->displayName() ?? 'Аккаунт Telegram' }}</p>
                        @if ($telegramAccount->username)
                            <p class="text-zinc-500 dark:text-zinc-400">&commat;{{ $telegramAccount->username }}</p>
                        @endif
                    </div>

                    @if ($telegramAccount->isMuted())
                        <div role="status">
                            <x-alert text="Бот заблокирован, и сообщения не доходят. Запустите бота в Telegram — сообщения вернутся." color="amber" light />
                        </div>
                    @endif

                    <x-button
                        wire:click="disconnectTelegram"
                        wire:confirm="Отключить Telegram? Сообщения о готовых генерациях перестанут приходить."
                        text="Отключить"
                        icon="x-mark"
                        loading="disconnectTelegram"
                        outline
                        color="red"
                        class="border-red-200! text-red-600! dark:border-red-400/30! dark:text-red-300! dark:[&_svg]:text-red-300! dark:hover:bg-red-500/10!"
                    />
                @else
                    <p class="text-sm text-zinc-600 dark:text-zinc-400">
                        Подключите Telegram — бот пришлёт сообщение, когда генерация изображения или видео будет готова,
                        и откроет кабинет прямо в Telegram.
                    </p>

                    <x-button :href="$botLink" target="_blank" rel="noopener" text="Подключить Telegram" icon="paper-airplane" />
                @endif
            </div>
        </x-card>
    @endif
</div>
