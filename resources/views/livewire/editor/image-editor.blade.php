<div class="h-dvh w-full">
    {{--
        Настройки монтирования уходят браузеру атрибутом: скрипт раздела читает их
        и вызывает `createEditor`. Livewire в контейнер холста не заглядывает —
        сцену держит пакет редактора.
    --}}
    <div
        wire:ignore
        data-editor="{{ $this->mountSettings->toJson() }}"
        class="h-dvh w-full"
    ></div>

    <a
        href="{{ route('images.index') }}"
        wire:navigate
        class="absolute bottom-3 left-3 z-30 rounded-md bg-zinc-800/90 px-3 py-1 text-xs text-zinc-200 hover:bg-zinc-700"
    >
        К изображениям
    </a>
</div>
