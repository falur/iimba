<div>
    <h1 class="text-3xl font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">Ещё пара шагов</h1>

    <p class="mt-4 text-sm text-zinc-600 dark:text-zinc-400">
        Укажите имя и подтвердите документы — после этого откроется кабинет.
    </p>

    <form wire:submit="save" class="mt-6 space-y-5">
        <x-input id="name" label="Как к вам обращаться" placeholder="Ваше имя" icon="user" autocomplete="name" autofocus wire:model="name" />

        <div class="space-y-3">
            <x-checkbox wire:model="personalDataAccepted" invalidate aria-describedby="personalDataAccepted-error">
                <x-slot:label>
                    Согласен на обработку персональных данных согласно
                    <a href="{{ route('legal.personal-data') }}" target="_blank" class="underline underline-offset-2 hover:no-underline">политике</a>.
                </x-slot:label>
            </x-checkbox>
            <div id="personalDataAccepted-error"><x-error property="personalDataAccepted" /></div>

            <x-checkbox wire:model="termsAccepted" invalidate aria-describedby="termsAccepted-error">
                <x-slot:label>
                    Принимаю
                    <a href="{{ route('legal.terms') }}" target="_blank" class="underline underline-offset-2 hover:no-underline">условия использования</a>.
                </x-slot:label>
            </x-checkbox>
            <div id="termsAccepted-error"><x-error property="termsAccepted" /></div>
        </div>

        <x-button type="submit" loading="save" text="Продолжить" icon="arrow-right" position="right" round="xl" class="w-full" />
    </form>

    <form method="POST" action="{{ route('logout') }}" class="mt-6 text-center">
        @csrf
        <x-button class="dark:text-zinc-300! dark:[&_svg]:text-zinc-300! dark:hover:bg-zinc-800!" type="submit" text="Выйти" flat color="zinc" />
    </form>
</div>
