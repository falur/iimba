@props([
    'action' => 'startGeneration',
    'label' => 'Создать',
    'busyLabel' => 'Запускаем генерацию…',
    'required' => [],
    'sourceRequired' => false,
    'unavailable' => false,
    'targets' => 'startGeneration',
    'type' => 'button',
    'errorFields' => ['prompt', 'sourceFile', 'sourceGenerationId', 'imageModelId', 'videoModelId', 'audioModelId', 'audioVoiceId', 'lyrics', 'durationSeconds', 'rangeStartSeconds', 'rangeEndSeconds', 'imagesCount', 'parameterValues'],
])
<div
    x-data="iimbaGenerationSubmit($wire)"
    x-effect="sourceChanged()"
    data-config="{{ json_encode(['label' => $label, 'required' => (object) $required, 'sourceRequired' => $sourceRequired, 'unavailable' => $unavailable, 'errors' => (object) collect($errors->getMessages())->filter(fn ($messages, $field) => collect($errorFields)->contains(fn ($prefix) => $field === $prefix || str_starts_with($field, $prefix.'.')))->all()]) }}"
    x-on:livewire-upload-start.window="upload($event, 'start')"
    x-on:livewire-upload-finish.window="upload($event, 'finish')"
    x-on:livewire-upload-error.window="upload($event, 'error')"
    x-on:livewire-upload-cancel.window="upload($event, 'cancel')"
    {{ $attributes->class(['min-w-0']) }}
>
    <button
        type="{{ $type }}"
        @if ($type === 'button') wire:click="{{ $action }}" @endif
        x-on:click="blockClick($event)"
        x-bind:disabled="blocked"
        x-bind:aria-label="label"
        wire:loading.attr="disabled"
        wire:target="{{ $targets }}"
        x-bind:class="issue && !uploading ? 'border-red-500 bg-red-50 text-red-700 dark:bg-red-950 dark:text-red-200' : 'border-indigo-600 bg-indigo-600 text-white'"
        class="flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border-2 px-3 py-2.5 text-sm font-semibold leading-snug transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-400 disabled:cursor-not-allowed"
    >
        <span wire:loading.remove wire:target="{{ $targets }}" class="min-w-0">
            <span class="flex items-center justify-center gap-2" role="status" aria-live="polite">
                <svg x-cloak x-show="uploading" class="size-5 shrink-0 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" opacity=".3"/><path d="M12 3a9 9 0 0 1 9 9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                <span class="break-words" x-text="label">{{ $label }}</span>
            </span>
        </span>
        <span wire:loading.flex wire:target="{{ $action }}" class="items-center justify-center gap-2" role="status">
            <svg class="size-5 shrink-0 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" opacity=".3"/><path d="M12 3a9 9 0 0 1 9 9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
            <span x-text="uploading ? 'Загрузка файла…' : @js($busyLabel)">{{ $busyLabel }}</span>
        </span>
        @if ($targets !== $action)
            <span wire:loading.flex wire:target="{{ collect(explode(',', $targets))->reject(fn ($target) => $target === $action)->implode(',') }}" class="items-center justify-center gap-2" role="status">
                <svg class="size-5 shrink-0 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" opacity=".3"/><path d="M12 3a9 9 0 0 1 9 9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                <span x-text="uploading ? 'Загрузка файла…' : 'Обновляем параметры…'">Обновляем параметры…</span>
            </span>
        @endif
    </button>
</div>
