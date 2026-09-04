<div>
    <h1 class="text-xl font-semibold text-zinc-900">Вход</h1>

    @if ($notice !== '')
        <p class="mt-4 rounded-lg bg-zinc-100 px-4 py-3 text-sm text-zinc-700">{{ $notice }}</p>
    @endif

    @if ($step === \App\Livewire\Auth\Login::STEP_EMAIL)
        <p class="mt-4 text-sm text-zinc-600">
            Укажите адрес почты — пришлём одноразовый код. Пароль не нужен.
        </p>

        <form wire:submit="requestCode" class="mt-6 space-y-4">
            <div>
                <label for="email" class="block text-sm font-medium text-zinc-900">Адрес почты</label>
                <input id="email"
                       type="email"
                       autocomplete="email"
                       autofocus
                       wire:model="email"
                       class="mt-1 w-full rounded-lg border border-zinc-300 px-3 py-2 text-sm outline-none focus:border-zinc-900">
                @error('email')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit"
                    wire:loading.attr="disabled"
                    class="w-full cursor-pointer rounded-lg bg-zinc-900 px-4 py-2.5 text-sm font-medium text-white transition hover:bg-zinc-700 disabled:cursor-not-allowed disabled:opacity-60">
                <span wire:loading.remove wire:target="requestCode">Получить код</span>
                <span wire:loading wire:target="requestCode">Отправляем…</span>
            </button>
        </form>
    @else
        <p class="mt-4 text-sm text-zinc-600">
            Код отправлен на <span class="font-medium text-zinc-900">{{ $email }}</span>.
        </p>

        <form wire:submit="verifyCode" class="mt-6 space-y-4">
            <div>
                <label for="code" class="block text-sm font-medium text-zinc-900">Код из письма</label>
                <input id="code"
                       type="text"
                       inputmode="numeric"
                       autocomplete="one-time-code"
                       maxlength="6"
                       autofocus
                       wire:model="code"
                       class="mt-1 w-full rounded-lg border border-zinc-300 px-3 py-2 text-center text-lg tracking-[0.5em] outline-none focus:border-zinc-900">
                @error('code')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <button type="submit"
                    wire:loading.attr="disabled"
                    class="w-full cursor-pointer rounded-lg bg-zinc-900 px-4 py-2.5 text-sm font-medium text-white transition hover:bg-zinc-700 disabled:cursor-not-allowed disabled:opacity-60">
                <span wire:loading.remove wire:target="verifyCode">Войти</span>
                <span wire:loading wire:target="verifyCode">Проверяем…</span>
            </button>
        </form>

        <div class="mt-6 flex items-center justify-between text-sm">
            <button type="button"
                    wire:click="resendCode"
                    wire:loading.attr="disabled"
                    class="cursor-pointer text-zinc-600 underline underline-offset-2 hover:text-zinc-900 hover:no-underline disabled:cursor-not-allowed disabled:opacity-60">
                Отправить код ещё раз
            </button>

            <a href="{{ route('login') }}" wire:navigate class="text-zinc-600 underline underline-offset-2 hover:text-zinc-900 hover:no-underline">
                Другой адрес
            </a>
        </div>
    @endif

    <p class="mt-8 text-xs text-zinc-500">
        Продолжая, вы соглашаетесь с
        <a href="{{ route('legal.terms') }}" class="underline underline-offset-2 hover:no-underline">условиями использования</a>
        и
        <a href="{{ route('legal.personal-data') }}" class="underline underline-offset-2 hover:no-underline">политикой обработки персональных данных</a>.
    </p>
</div>
