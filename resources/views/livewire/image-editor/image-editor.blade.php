<div class="h-full min-h-0 w-full">
    {{-- Поддерево принадлежит Vue: без `wire:ignore` обновление компонента
         перерисовало бы смонтированный редактор. Настройки монтирования уходят
         data-атрибутом контейнера, а не глобальной переменной, — скрипт раздела
         читает их оттуда и передаёт в `createEditor`. --}}
    <div
        wire:ignore
        id="image-editor"
        data-image-editor
        data-settings="{{ $this->mountSettings->toJson(JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}"
        class="h-full w-full"
    >
        <noscript>
            <p class="p-6 text-sm text-zinc-600 dark:text-zinc-300">
                Редактор изображений работает в браузере. Включите JavaScript, чтобы им пользоваться.
            </p>
        </noscript>
    </div>
</div>
