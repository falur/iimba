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
</div>
