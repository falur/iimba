<div>
    <h1 class="text-3xl font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">Вход</h1>

    @if ($notice !== '')
        <div class="mt-5" role="status">
            <x-alert color="primary" light>{{ $notice }}</x-alert>
        </div>
    @endif

    @if ($step === \App\Livewire\Auth\Login::STEP_EMAIL)
        <p class="mt-4 text-sm text-zinc-600 dark:text-zinc-400">
            Укажите адрес почты — пришлём одноразовый код. Пароль не нужен.
        </p>

        <form wire:submit="requestCode" class="mt-6 space-y-4">
            <x-input id="email" type="email" label="Адрес почты" placeholder="you@example.com" icon="envelope" autocomplete="email" autofocus wire:model="email" />

            <x-button type="submit" loading="requestCode" text="Получить код" icon="arrow-right" position="right" round="xl" class="w-full" />
        </form>

        @if ($socialProviders !== [])
            <div class="mt-6 flex items-center gap-3" aria-hidden="true">
                <span class="h-px flex-1 bg-zinc-200 dark:bg-zinc-700"></span>
                <span class="text-xs text-zinc-500 dark:text-zinc-400">или</span>
                <span class="h-px flex-1 bg-zinc-200 dark:bg-zinc-700"></span>
            </div>

            {{-- Ссылка уходит обычным переходом браузера: следом идёт переадресация на чужой домен. --}}
            <div class="mt-6 space-y-3">
                @foreach ($socialProviders as $socialProvider)
                    <x-button
                        :href="route('auth.social.redirect', $socialProvider)"
                        :text="'Войти через '.$socialProvider->title()"
                        outline
                        color="zinc"
                        round="xl"
                        class="w-full dark:text-zinc-200! dark:border-zinc-600! dark:hover:bg-zinc-800!"
                    />
                @endforeach
            </div>
        @endif
    @else
        <p class="mt-4 text-sm text-zinc-600 dark:text-zinc-400">
            Код отправлен на <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $email }}</span>.
        </p>

        <form wire:submit="verifyCode" class="mt-6 space-y-4">
            <x-input id="code" label="Код из письма" hint="6 цифр из письма. Код действует 10 минут." type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" autofocus wire:model="code" class="text-center text-xl tracking-[0.4em]" />

            <x-button type="submit" loading="verifyCode" text="Войти" round="xl" class="w-full" />
        </form>

        <div class="mt-6 flex flex-wrap items-center justify-between gap-2 text-sm">
            <x-button wire:click="resendCode" loading="resendCode" text="Отправить код ещё раз" flat sm round="lg" />

            <x-button class="dark:text-zinc-300! dark:[&_svg]:text-zinc-300! dark:hover:bg-zinc-800!" :href="route('login')" wire:navigate text="Другой адрес" flat color="zinc" sm />
        </div>
    @endif

    <p class="mt-8 text-xs text-zinc-500 dark:text-zinc-400">
        Продолжая, вы соглашаетесь с
        <a href="{{ route('legal.terms') }}" wire:navigate class="underline underline-offset-2 hover:no-underline">условиями использования</a>
        и
        <a href="{{ route('legal.personal-data') }}" wire:navigate class="underline underline-offset-2 hover:no-underline">политикой обработки персональных данных</a>.
    </p>
</div>
