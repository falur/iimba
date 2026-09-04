<div>
    <h1 class="text-xl font-semibold text-zinc-900">Ещё пара шагов</h1>

    <p class="mt-4 text-sm text-zinc-600">
        Укажите имя и подтвердите документы — после этого откроется кабинет.
    </p>

    <form wire:submit="save" class="mt-6 space-y-5">
        <div>
            <label for="name" class="block text-sm font-medium text-zinc-900">Как к вам обращаться</label>
            <input id="name"
                   type="text"
                   autocomplete="name"
                   autofocus
                   wire:model="name"
                   class="mt-1 w-full rounded-lg border border-zinc-300 px-3 py-2 text-sm outline-none focus:border-zinc-900">
            @error('name')
                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <div class="space-y-3">
            <label class="flex items-start gap-3 text-sm text-zinc-700">
                <input type="checkbox"
                       wire:model="personalDataAccepted"
                       class="mt-0.5 size-4 shrink-0 rounded border-zinc-300 text-zinc-900 focus:ring-zinc-900">
                <span>
                    Согласен на обработку персональных данных согласно
                    <a href="{{ route('legal.personal-data') }}" target="_blank" class="underline underline-offset-2 hover:no-underline">политике</a>.
                </span>
            </label>
            @error('personalDataAccepted')
                <p class="text-sm text-red-600">{{ $message }}</p>
            @enderror

            <label class="flex items-start gap-3 text-sm text-zinc-700">
                <input type="checkbox"
                       wire:model="termsAccepted"
                       class="mt-0.5 size-4 shrink-0 rounded border-zinc-300 text-zinc-900 focus:ring-zinc-900">
                <span>
                    Принимаю
                    <a href="{{ route('legal.terms') }}" target="_blank" class="underline underline-offset-2 hover:no-underline">условия использования</a>.
                </span>
            </label>
            @error('termsAccepted')
                <p class="text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <button type="submit"
                wire:loading.attr="disabled"
                class="w-full cursor-pointer rounded-lg bg-zinc-900 px-4 py-2.5 text-sm font-medium text-white transition hover:bg-zinc-700 disabled:cursor-not-allowed disabled:opacity-60">
            <span wire:loading.remove wire:target="save">Продолжить</span>
            <span wire:loading wire:target="save">Сохраняем…</span>
        </button>
    </form>

    <form method="POST" action="{{ route('logout') }}" class="mt-6 text-center">
        @csrf
        <button type="submit" class="cursor-pointer text-sm text-zinc-500 underline underline-offset-2 hover:text-zinc-900 hover:no-underline">
            Выйти
        </button>
    </form>
</div>
