<div @if ($this->hasPendingGenerations) wire:poll.5s @endif class="audio-studio mx-auto w-full max-w-[1480px] pb-20 lg:pb-0" x-data
    x-on:audio-generation-started.window="$nextTick(() => {
        const generation = document.getElementById('audio-generation-' + $event.detail.generationId);
        if (generation) {
            generation.focus({ preventScroll: true });
            generation.scrollIntoView({ block: 'start', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' });
        }
    })"
>
    <div class="mb-3 flex flex-wrap items-end justify-between gap-4 lg:mb-7">
        <div class="flex items-center gap-2 lg:block">
            <a href="{{ route('app') }}" wire:navigate aria-label="Личный кабинет" class="inline-flex size-9 items-center justify-center rounded-lg lg:mb-4 lg:h-auto lg:w-auto lg:justify-start gap-2 text-xs font-medium text-zinc-500 transition hover:text-indigo-600 dark:text-zinc-400 dark:hover:text-indigo-400">
                <x-icon name="arrow-left" class="size-4 lg:size-3.5" /> <span class="hidden lg:inline">Личный кабинет</span>
            </a>
            <div class="flex items-center gap-3">
                <span class="hidden size-11 items-center justify-center rounded-2xl bg-indigo-600 lg:flex text-white shadow-lg shadow-indigo-500/20"><x-icon name="musical-note" class="size-6" /></span>
                <div>
                    <h1 class="text-lg font-semibold tracking-tight lg:text-3xl">Аудио</h1>
                    <p class="mt-1 hidden text-sm text-zinc-500 lg:block dark:text-zinc-400">Голос, музыка и звуки по описанию, расшифровка записи в текст, изменение готовой записи и звук к своему ролику.</p>
                </div>
            </div>
        </div>
        <div class="flex shrink-0 items-center gap-2">
            <a href="#audio-gallery" x-on:click.prevent="$refs.generationHistory.focus({ preventScroll: true }); $refs.generationHistory.scrollIntoView({ block: 'start', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' })" class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border border-zinc-200 px-3 py-2 text-xs font-medium text-zinc-700 transition hover:bg-zinc-100 focus-visible:outline-2 focus-visible:outline-indigo-400 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800 sm:text-sm">
                <x-icon name="clock" class="size-4" />
                История
            </a>
        </div>
    </div>

    <div class="grid items-start gap-6 lg:grid-cols-[360px_minmax(0,1fr)] xl:grid-cols-[400px_minmax(0,1fr)]">
        <section x-ref="generationForm" tabindex="-1" aria-label="Настройки генерации" class="scroll-mt-6 outline-none min-w-0 rounded-3xl border border-zinc-200/80 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
            <div class="space-y-4 p-4 lg:space-y-6 lg:p-6">
                <div class="grid grid-cols-2 gap-1 rounded-xl bg-zinc-100 p-1 sm:grid-cols-4 dark:bg-zinc-950" aria-label="Вид генерации">
                    @foreach (\App\Enums\AudioKind::cases() as $availableKind)
                        <button type="button" wire:key="kind-{{ $availableKind->value }}" wire:click="setKind('{{ $availableKind->value }}')" aria-pressed="{{ $kind === $availableKind->value ? 'true' : 'false' }}"
                            @class(['rounded-lg px-2 py-2.5 text-xs font-medium transition focus-visible:outline-2 focus-visible:outline-indigo-500 sm:text-sm', 'bg-white text-indigo-600 shadow-sm dark:bg-zinc-800 dark:text-indigo-300' => $kind === $availableKind->value, 'text-zinc-500 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white' => $kind !== $availableKind->value])>
                            {{ $availableKind->label() }}
                        </button>
                    @endforeach
                </div>

                @if ($this->selectedKind->usesOperation())
                    <div class="space-y-2">
                        <p class="text-sm font-semibold">Что сделать с записью</p>
                        <div class="grid grid-cols-2 gap-1 rounded-xl bg-zinc-100 p-1 dark:bg-zinc-800/60" role="group" aria-label="Операция">
                            @foreach (\App\Enums\AudioOperation::cases() as $availableOperation)
                                <button type="button" wire:key="operation-{{ $availableOperation->value }}" wire:click="setOperation('{{ $availableOperation->value }}')" aria-pressed="{{ $operation === $availableOperation->value ? 'true' : 'false' }}"
                                    @class(['rounded-lg px-2 py-2.5 text-xs font-medium transition focus-visible:outline-2 focus-visible:outline-indigo-500', 'bg-white text-indigo-600 shadow-sm dark:bg-zinc-800 dark:text-indigo-300' => $operation === $availableOperation->value, 'text-zinc-500 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white' => $operation !== $availableOperation->value])>
                                    {{ $availableOperation->label() }}
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="space-y-2" x-data="{ expanded: false }" @click.outside="expanded = false" @keydown.escape.stop="expanded = false">
                    <p id="audio-model-label" class="text-sm font-semibold">Модель</p>
                    <button type="button" @click="expanded = !expanded" :aria-expanded="expanded" aria-controls="audio-model-list" aria-labelledby="audio-model-label audio-model-current" class="flex w-full items-center gap-3 rounded-xl border border-zinc-200 p-3 text-left transition hover:border-indigo-400 focus-visible:outline-2 focus-visible:outline-indigo-500 dark:border-zinc-700">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-teal-50 text-teal-600 dark:bg-teal-500/10 dark:text-teal-400"><x-icon name="musical-note" class="size-5" /></span>
                        <span id="audio-model-current" class="min-w-0 flex-1 break-words text-sm font-medium">{{ $this->selectedModel?->displayName() ?? 'Выберите модель' }}</span>
                        <x-icon name="chevron-down" class="size-4 shrink-0 text-zinc-400" />
                    </button>
                    <div id="audio-model-list" x-show="expanded" x-cloak class="max-h-72 space-y-2 overflow-y-auto overscroll-contain rounded-xl border border-zinc-200 p-2 dark:border-zinc-700">
                        @forelse ($this->models as $model)
                            <button type="button" wire:key="audio-model-{{ $model->id }}" wire:click="selectModel({{ $model->id }})" @click="expanded = false" aria-pressed="{{ $audioModelId === $model->id ? 'true' : 'false' }}"
                                @class(['w-full rounded-lg p-3 text-left transition focus-visible:outline-2 focus-visible:outline-indigo-500', 'bg-indigo-50 dark:bg-indigo-500/15' => $audioModelId === $model->id, 'hover:bg-zinc-50 dark:hover:bg-zinc-800' => $audioModelId !== $model->id])>
                                <span class="block text-sm font-semibold">{{ $model->name }}</span>
                                @if ($model->description !== null)
                                    <span class="mt-1 block text-xs leading-relaxed text-zinc-500 dark:text-zinc-400">{{ $model->description }}</span>
                                @endif
                                <span class="mt-2 block text-xs font-medium text-indigo-600 dark:text-indigo-400">
                                    примерно {{ \App\Support\Money::format($model->estimatedPrice) }} {{ $model->priceBasisLabel }}
                                </span>
                            </button>
                        @empty
                            <p class="p-3 text-sm text-zinc-500 dark:text-zinc-400">Для этого вида пока нет доступных моделей.</p>
                        @endforelse
                    </div>
                    @if ($this->selectedModel?->displayDescription() !== null)
                        <p class="text-xs leading-relaxed text-zinc-500 dark:text-zinc-400">{{ $this->selectedModel->displayDescription() }}</p>
                    @endif
                    <x-error property="audioModelId" />
                </div>

                @if ($this->selectedModel?->requiresSourceFile())
                    <div class="space-y-2">
                        <label for="audio-source" class="text-sm font-semibold">{{ $this->sourceFileTitle }}</label>
                        <div
                            x-data="{ dragging: false, uploading: false, uploadFailed: false }"
                            x-on:livewire-upload-start="uploading = true; uploadFailed = false"
                            x-on:livewire-upload-finish="uploading = false; $refs.sourceInput.value = ''"
                            x-on:livewire-upload-error="uploading = false; uploadFailed = true"
                            x-on:livewire-upload-cancel="uploading = false"
                            x-on:dragover.prevent="dragging = !uploading && $event.dataTransfer.types.includes('Files')"
                            x-on:dragleave.prevent="if (!$el.contains($event.relatedTarget)) dragging = false"
                            x-on:drop.prevent="dragging = false; if (!uploading && $event.dataTransfer.files.length) { const files = new DataTransfer(); files.items.add($event.dataTransfer.files[0]); $refs.sourceInput.files = files.files; $refs.sourceInput.dispatchEvent(new Event('change', { bubbles: true })); }"
                            :class="dragging ? 'border-indigo-500 bg-indigo-50 dark:bg-indigo-500/10' : 'border-zinc-300 bg-zinc-50/60 dark:border-zinc-700 dark:bg-zinc-950/50'"
                            class="rounded-2xl border-2 border-dashed p-4 transition"
                        >
                            <input x-ref="sourceInput" id="audio-source" type="file" wire:model="sourceFile" accept="{{ $this->sourceFileAccept }}" aria-label="{{ $this->sourceFileTitle }}" class="sr-only" :disabled="uploading">
                            <button type="button" x-on:click="$refs.sourceInput.click()" :disabled="uploading" class="flex w-full flex-col items-center gap-3 rounded-xl text-center focus-visible:outline-2 focus-visible:outline-indigo-500 disabled:cursor-wait">
                                <span class="flex size-12 items-center justify-center rounded-2xl bg-indigo-500/10 text-indigo-600 dark:text-indigo-400"><x-icon name="musical-note" class="size-6" /></span>
                                <span class="text-sm font-medium text-slate-700 dark:text-zinc-200">Перетащите {{ mb_strtolower($this->sourceFileTitle) }} сюда</span>
                                <span class="text-xs text-indigo-600 dark:text-indigo-400">или нажмите, чтобы выбрать файл</span>
                            </button>
                            @if ($sourceFile !== null || $this->sourceMedia !== null)
                                <div class="mt-3 flex min-w-0 items-center justify-between gap-3" wire:loading.remove wire:target="sourceFile">
                                    <span class="min-w-0 break-all text-xs text-slate-500 dark:text-zinc-400">{{ $this->sourceFileName }}</span>
                                    <button type="button" wire:click="clearSourceFile" x-on:click="$refs.sourceInput.value = ''; uploadFailed = false" :disabled="uploading" class="shrink-0 rounded-lg px-2 py-1 text-xs text-slate-600 hover:text-indigo-600 focus-visible:outline-2 focus-visible:outline-indigo-500 disabled:opacity-50 dark:text-zinc-300">Убрать</button>
                                </div>
                            @endif
                            <p x-cloak x-show="uploading" role="status" class="mt-3 text-xs text-indigo-600 dark:text-indigo-400">Файл загружается…</p>
                            <p x-cloak x-show="uploadFailed" role="alert" class="mt-3 text-xs text-red-600 dark:text-red-400">Не удалось загрузить файл. Попробуйте ещё раз.</p>
                        </div>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $this->sourceFileHint }}</p>
                        <x-error property="sourceFile" />
                        @if ($sourceFile !== null || $this->sourceMedia !== null)
                            @if ($this->sourceDurationSeconds !== null)
                                <p class="px-1 text-xs text-zinc-500 dark:text-zinc-400">Длительность {{ $this->selectedModel?->source_file_kind?->genitive() }}: {{ $this->sourceDurationSeconds }} с</p>
                            @endif
                        @endif
                        @if ($this->isSourceUnreadable)
                            <x-alert text="{{ $this->sourceFileTitle }} не прочитан{{ $this->selectedModel?->source_file_kind?->isVideo() ? '' : 'а' }}. Попробуйте другой файл: {{ $this->sourceFileHint }}" icon="exclamation-triangle" color="red" light />
                        @endif
                        @if ($this->isSourceTooLong)
                            <x-alert text="Файл длиннее, чем принимает модель: не больше {{ $this->selectedModel->duration_max }} с." icon="exclamation-triangle" color="red" light />
                        @endif
                        @if (count($this->sourceCandidates) > 0)
                            <div class="space-y-1 rounded-xl border border-zinc-200 p-2 dark:border-zinc-700">
                                <p class="px-1 text-xs font-semibold text-zinc-500 dark:text-zinc-400">Или возьмите готовое из своей истории: последние {{ $this->sourceCandidatesLimit }}</p>
                                <div class="max-h-40 space-y-1 overflow-y-auto overscroll-contain">
                                    @foreach ($this->sourceCandidates as $candidate)
                                        <button type="button" wire:key="audio-source-{{ $candidate::class }}-{{ $candidate->id }}" wire:click="selectSource({{ $candidate->id }})"
                                            aria-pressed="{{ $sourceGenerationId === $candidate->id ? 'true' : 'false' }}"
                                            @class(['block w-full truncate rounded-lg p-2 text-left text-sm transition focus-visible:outline-2 focus-visible:outline-indigo-500', 'bg-indigo-50 dark:bg-indigo-500/15' => $sourceGenerationId === $candidate->id, 'hover:bg-zinc-50 dark:hover:bg-zinc-800' => $sourceGenerationId !== $candidate->id])>
                                            <span class="block truncate font-medium">{{ $candidate->prompt === '' ? 'Без описания' : $candidate->prompt }}</span>
                                            <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ $candidate->created_at?->format('d.m.Y H:i') }}</span>
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>
                @endif

                @if ($this->selectedModel?->acceptsPrompt())
                    <div class="space-y-2">
                        <div class="flex items-center justify-between gap-2">
                            <label for="audio-prompt" class="text-sm font-semibold">{{ $this->selectedKind->promptLabel() }}</label>
                            <span class="text-xs text-zinc-400" aria-live="polite">
                                {{ mb_strlen($prompt) }}@if ($this->selectedModel?->max_prompt_characters !== null)/{{ $this->selectedModel->max_prompt_characters }}@endif {{ trans_choice('знак|знака|знаков', $this->selectedModel?->max_prompt_characters ?? mb_strlen($prompt)) }}
                            </span>
                        </div>
                        <textarea x-ref="audioPrompt" id="audio-prompt" wire:model.live.debounce.750ms="prompt" rows="6"
                            placeholder="{{ $this->selectedKind === \App\Enums\AudioKind::Speech ? 'Введите текст, который нужно озвучить…' : 'Опишите звучание: инструменты, темп, настроение…' }}"
                            class="block w-full resize-y rounded-xl border border-zinc-200 bg-zinc-50/60 p-4 text-sm leading-relaxed placeholder:text-zinc-400 focus:border-indigo-400 focus:outline-2 focus:outline-indigo-500/20 dark:border-zinc-700 dark:bg-zinc-950/50 dark:placeholder:text-zinc-500"></textarea>
                        <x-error property="prompt" />
                    </div>
                @endif

                @if ($this->selectedModel?->rangeForm() !== null)
                    <div class="grid grid-cols-2 gap-3">
                        @if ($this->selectedModel->range_start_field !== null)
                            <div class="space-y-2">
                                <label for="audio-range-start" class="text-sm font-semibold">{{ $this->selectedModel->rangeForm()->startLabel() }}</label>
                                <input id="audio-range-start" type="number" wire:model.live.debounce.500ms="rangeStartSeconds" min="0" max="{{ $this->rangeMaxSeconds }}" step="1" class="block w-full rounded-xl border border-zinc-200 bg-zinc-50/60 p-3 text-sm dark:border-zinc-700 dark:bg-zinc-950/50">
                                <x-error property="rangeStartSeconds" />
                            </div>
                        @endif
                        @if ($this->selectedModel->range_end_field !== null)
                            <div class="space-y-2">
                                <label for="audio-range-end" class="text-sm font-semibold">{{ $this->selectedModel->rangeForm()->endLabel() }}</label>
                                <input id="audio-range-end" type="number" wire:model.live.debounce.500ms="rangeEndSeconds" min="0" max="{{ $this->rangeMaxSeconds }}" step="1" class="block w-full rounded-xl border border-zinc-200 bg-zinc-50/60 p-3 text-sm dark:border-zinc-700 dark:bg-zinc-950/50">
                                <x-error property="rangeEndSeconds" />
                            </div>
                        @endif
                    </div>
                @endif

                @if ($this->selectedModel?->acceptsLyrics())
                    <div class="space-y-2">
                        <label for="audio-lyrics" class="text-sm font-semibold">Текст песни@if ($this->selectedModel->requiresLyrics()) <span class="text-xs font-normal text-zinc-500 dark:text-zinc-400">— эта модель без него не работает</span>@endif</label>
                        <textarea id="audio-lyrics" wire:model.live.debounce.750ms="lyrics" rows="4" maxlength="5000" @if ($this->selectedModel->requiresLyrics()) required @endif placeholder="Слова, которые нужно спеть…" class="block w-full resize-y rounded-xl border border-zinc-200 bg-zinc-50/60 p-4 text-sm leading-relaxed placeholder:text-zinc-400 focus:border-indigo-400 focus:outline-2 focus:outline-indigo-500/20 dark:border-zinc-700 dark:bg-zinc-950/50 dark:placeholder:text-zinc-500"></textarea>
                        <x-error property="lyrics" />
                    </div>
                @endif

                @if ($this->selectedModel?->acceptsVoice())
                    <div wire:key="audio-voices-{{ $audioModelId }}" class="space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-sm font-semibold">Голос</p>
                            @if (count($this->languages) > 0)
                                <select wire:model.live="language" aria-label="Язык голоса" class="rounded-lg border border-zinc-200 bg-white px-2 py-1 text-xs dark:border-zinc-700 dark:bg-zinc-900">
                                    <option value="">Все языки</option>
                                    @foreach ($this->languages as $availableLanguage)
                                        <option value="{{ $availableLanguage }}">{{ mb_strtoupper($availableLanguage) }}</option>
                                    @endforeach
                                </select>
                            @endif
                        </div>
                        <div class="max-h-60 space-y-1 overflow-y-auto overscroll-contain rounded-xl border border-zinc-200 p-2 dark:border-zinc-700">
                            @forelse ($this->voices as $voice)
                                <div wire:key="audio-voice-{{ $voice->id }}" @class(['flex items-center gap-2 rounded-lg p-2 transition', 'bg-indigo-50 dark:bg-indigo-500/15' => $audioVoiceId === $voice->id])>
                                    <button type="button" wire:click="$set('audioVoiceId', {{ $voice->id }})" aria-pressed="{{ $audioVoiceId === $voice->id ? 'true' : 'false' }}" class="min-w-0 flex-1 text-left text-sm focus-visible:outline-2 focus-visible:outline-indigo-500">
                                        <span class="block truncate font-medium">{{ $voice->name }}</span>
                                        @if ($voice->language !== null)
                                            <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ mb_strtoupper($voice->language) }}</span>
                                        @endif
                                    </button>
                                    @if ($voice->previewUrl !== null)
                                        <audio src="{{ $voice->previewUrl }}" controls preload="none" aria-label="Образец голоса {{ $voice->name }}" class="h-8 w-40 shrink-0"></audio>
                                    @endif
                                </div>
                            @empty
                                <p class="p-2 text-sm text-zinc-500 dark:text-zinc-400">Для этого языка голосов нет.</p>
                            @endforelse
                        </div>
                        <x-error property="audioVoiceId" />
                    </div>
                @endif

                @if ($this->selectedModel?->offersDurationChoice())
                    <div class="space-y-2">
                        <label for="audio-duration" class="text-sm font-semibold">Длительность, секунды</label>
                        <input id="audio-duration" type="number" wire:model.live.debounce.500ms="durationSeconds" min="{{ $this->selectedModel->duration_min }}" max="{{ $this->selectedModel->duration_max }}" step="1" class="block w-full rounded-xl border border-zinc-200 bg-zinc-50/60 p-3 text-sm dark:border-zinc-700 dark:bg-zinc-950/50">
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">От {{ $this->selectedModel->duration_min }} до {{ $this->selectedModel->duration_max }} с.</p>
                        <x-error property="durationSeconds" />
                    </div>
                @endif

                <div aria-label="Запуск генерации" class="m-0! fixed inset-x-0 bottom-[calc(3rem+max(0.25rem,env(safe-area-inset-bottom)))] z-30 grid grid-cols-[auto_minmax(0,1fr)] items-center gap-3 border-t border-zinc-200 bg-white/95 px-4 py-2 backdrop-blur-xl lg:static lg:grid-cols-1 lg:gap-4 lg:border-zinc-100 lg:bg-transparent lg:p-0 lg:pt-5 lg:backdrop-blur-none dark:border-zinc-700 dark:bg-zinc-900/95 lg:dark:border-zinc-800 lg:dark:bg-transparent">
                    <div class="flex flex-col gap-0.5 lg:flex-row lg:items-center lg:justify-between lg:gap-3" aria-live="polite">
                        <span class="text-[10px] text-zinc-500 lg:text-sm dark:text-zinc-400">Примерная цена</span>
                        <span class="whitespace-nowrap text-base font-semibold tracking-tight lg:text-xl">{{ $this->estimatedPrice === null ? '—' : \App\Support\Money::format($this->estimatedPrice) }}</span>
                    </div>
                    <x-generation-submit
                        :label="$this->selectedKind === \App\Enums\AudioKind::Transcription ? 'Расшифровать запись' : 'Создать аудио'"
                        :required="[
                            ...($this->selectedModel?->requiresPrompt() ? ['prompt' => 'Заполните: '.$this->selectedKind->promptLabel()] : []),
                            ...($this->selectedModel?->requiresLyrics() ? ['lyrics' => 'Введите текст песни'] : []),
                            ...($this->selectedModel?->acceptsVoice() ? ['audioVoiceId' => 'Выберите голос'] : []),
                            ...($this->selectedModel?->offersDurationChoice() ? ['durationSeconds' => 'Укажите длительность'] : []),
                            ...($this->selectedModel?->range_start_field !== null ? ['rangeStartSeconds' => 'Укажите начало диапазона'] : []),
                            ...($this->selectedModel?->range_end_field !== null ? ['rangeEndSeconds' => 'Укажите конец диапазона'] : []),
                        ]"
                        :source-required="$this->selectedModel?->requiresSourceFile() ?? false"
                        :unavailable="$this->selectedModel === null"
                        targets="startGeneration,selectModel,setKind,setOperation,prompt,lyrics,durationSeconds,language,audioVoiceId,rangeStartSeconds,rangeEndSeconds,sourceFile,clearSourceFile,selectSource"
                    />
                </div>
                <p class="text-center text-xs leading-relaxed text-zinc-500 dark:text-zinc-400">Точная сумма спишется по результату.<br>При ошибке удержание вернётся на баланс.</p>
            </div>
        </section>

        <div id="audio-gallery" x-ref="generationHistory" tabindex="-1" class="min-w-0 scroll-mt-6 space-y-6 outline-none">
            <section aria-labelledby="audio-gallery-title" class="min-h-[580px] rounded-3xl border border-zinc-200/80 bg-white p-5 shadow-sm sm:p-6 dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 pb-5 dark:border-zinc-800">
                    <div>
                        <h2 id="audio-gallery-title" class="text-lg font-semibold tracking-tight">История генераций</h2>
                        <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Всё, что вы озвучили, сочинили, расшифровали, изменили и добавили к своим роликам</p>
                    </div>
                    @if ($this->hasPendingGenerations)
                        <span role="status" class="inline-flex items-center gap-2 text-xs text-indigo-600 dark:text-indigo-400"><span class="size-2 rounded-full bg-indigo-500 motion-safe:animate-pulse"></span> Генерация в процессе</span>
                    @else
                        <span class="text-xs text-zinc-400">Сначала новые</span>
                    @endif
                </div>

                <div class="mt-5 space-y-3">
                    @forelse ($this->generations as $generation)
                        <article id="audio-generation-{{ $generation->id }}" tabindex="-1" aria-label="Генерация №{{ $generation->id }}" wire:key="generation-{{ $generation->id }}" class="scroll-mt-4 outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 flex min-w-0 flex-col gap-3 rounded-2xl border border-zinc-200 p-4 transition hover:border-indigo-300 dark:border-zinc-800 dark:hover:border-indigo-700">
                            <div class="flex flex-wrap items-center gap-2">
                                <x-badge :text="$generation->status->label()" :color="$generation->status === \App\Enums\MediaGenerationStatus::Failed ? 'red' : 'indigo'" light round />
                                <x-badge :text="$generation->kind->label()" color="zinc" light round />
                                @if ($generation->duration_seconds !== null)
                                    <x-badge :text="$generation->duration_seconds.' с'" color="zinc" light round />
                                @endif
                                <span class="ml-auto text-xs text-zinc-400">
                                    {{ $generation->charged_amount !== null ? 'Списано '.\App\Support\Money::format($generation->charged_amount) : ($generation->isHoldReturned() ? 'Возвращено ' : 'Удержано ').\App\Support\Money::format($generation->held_amount) }}
                                </span>
                            </div>

                            @if ($generation->prompt !== '')
                                <p class="line-clamp-2 break-words text-sm leading-relaxed text-zinc-700 dark:text-zinc-300">{{ $generation->prompt }}</p>
                            @endif

                            @if ($generation->hasTranscript())
                                <div x-data="{ expanded: false }" class="space-y-2 rounded-xl bg-zinc-50 p-3 dark:bg-zinc-950/50">
                                    <p x-ref="transcript-{{ $generation->id }}" :class="expanded ? '' : 'line-clamp-4'" class="whitespace-pre-line break-words text-sm leading-relaxed text-zinc-700 dark:text-zinc-300">{{ $generation->transcript }}</p>
                                    <div class="flex flex-wrap items-center gap-3">
                                        <button type="button" x-on:click="expanded = ! expanded" class="text-xs font-medium text-indigo-600 underline-offset-2 transition hover:underline focus-visible:outline-2 focus-visible:outline-indigo-500 dark:text-indigo-400" x-text="expanded ? 'Свернуть' : 'Показать целиком'">Показать целиком</button>
                                        <button type="button" x-data="{ copied: false }" x-on:click="navigator.clipboard.writeText($refs['transcript-{{ $generation->id }}'].textContent.trim()).then(() => { copied = true; setTimeout(() => copied = false, 2000) })" class="ml-auto inline-flex items-center gap-1.5 rounded-lg bg-white px-2.5 py-1.5 text-xs font-medium text-zinc-600 shadow-sm transition hover:text-indigo-600 focus-visible:outline-2 focus-visible:outline-indigo-500 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:text-indigo-400">
                                            <x-icon name="clipboard-document" class="size-3.5" /> <span x-text="copied ? 'Скопировано' : 'Копировать'">Копировать</span>
                                        </button>
                                    </div>
                                </div>
                            @endif

                            @php($source = $generation->sourceAudio())
                            @if ($source !== null)
                                @if ($generation->audioModel->source_file_kind?->isVideo())
                                    <video src="{{ $source->getUrl() }}" controls preload="none" aria-label="Исходный ролик генерации №{{ $generation->id }}" class="w-full rounded-xl"></video>
                                @else
                                    <audio src="{{ $source->getUrl() }}" controls preload="none" aria-label="Исходная запись генерации №{{ $generation->id }}" class="w-full"></audio>
                                @endif
                            @endif

                            @php($result = $generation->resultAudio())
                            @if ($result !== null)
                                <audio src="{{ $result->getUrl() }}" controls preload="none" aria-label="Результат генерации №{{ $generation->id }}" class="w-full"></audio>
                            @endif

                            @if ($generation->hasTracks())
                                <div class="space-y-2">
                                    @foreach ($generation->resultTracks() as $track)
                                        <div wire:key="track-{{ $track->id }}" class="space-y-1">
                                            <div class="flex items-center justify-between gap-2">
                                                <p class="text-xs font-medium text-zinc-600 dark:text-zinc-300">{{ $track->name }}</p>
                                                <a href="{{ $track->getUrl() }}" download class="text-xs font-medium text-indigo-600 underline-offset-2 transition hover:underline focus-visible:outline-2 focus-visible:outline-indigo-500 dark:text-indigo-400">Скачать</a>
                                            </div>
                                            <audio src="{{ $track->getUrl() }}" controls preload="none" aria-label="Дорожка «{{ $track->name }}» генерации №{{ $generation->id }}" class="w-full"></audio>
                                        </div>
                                    @endforeach
                                </div>
                            @endif

                            <p class="truncate text-xs text-zinc-400">{{ $generation->audioModel->displayName() }} · {{ $generation->created_at?->timezone('Europe/Moscow')->format('d.m H:i') }} МСК</p>

                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <x-button wire:click="openGeneration({{ $generation->id }})" text="Детали" icon="arrow-up-right" class="dark:text-zinc-300! dark:[&_svg]:text-zinc-300! dark:hover:bg-zinc-800!" flat color="zinc" sm />
                                @if ($generation->isCancellable())
                                    <x-button wire:click="cancelGeneration({{ $generation->id }})" text="Отменить" class="dark:text-zinc-300! dark:[&_svg]:text-zinc-300! dark:hover:bg-zinc-800!" flat color="zinc" sm />
                                @endif
                            </div>
                        </article>
                    @empty
                        <div class="flex min-h-[450px] flex-col items-center justify-center px-3 py-10 text-center">
                            <div aria-hidden="true" class="relative mb-8 flex h-32 w-44 items-center justify-center">
                                <div class="absolute left-2 top-4 h-24 w-20 -rotate-12 rounded-2xl border border-teal-200 bg-teal-50 dark:border-teal-800 dark:bg-teal-950"></div>
                                <div class="absolute right-2 top-4 h-24 w-20 rotate-12 rounded-2xl border border-indigo-200 bg-indigo-50 dark:border-indigo-800 dark:bg-indigo-950"></div>
                                <div class="relative flex h-28 w-24 items-center justify-center rounded-2xl border border-teal-200 bg-white text-teal-500 shadow-xl shadow-teal-500/10 dark:border-teal-700 dark:bg-zinc-900"><x-icon name="musical-note" class="size-10" /></div>
                            </div>
                            <h3 class="text-xl font-semibold tracking-tight">Пока тихо</h3>
                            <p class="mt-3 max-w-sm text-sm leading-relaxed text-zinc-500 dark:text-zinc-400">Озвучьте текст, сочините трек, создайте звуковой эффект или расшифруйте запись.</p>
                            @if ($this->selectedModel?->requiresSourceFile())
                                <button type="button" @click="document.getElementById('audio-source').focus(); document.getElementById('audio-source').scrollIntoView({ block: 'center', behavior: 'smooth' })" class="mt-6 inline-flex items-center gap-2 rounded-xl bg-indigo-50 px-4 py-2.5 text-sm font-medium text-indigo-600 transition hover:bg-indigo-100 focus-visible:outline-2 focus-visible:outline-indigo-500 dark:bg-indigo-500/10 dark:text-indigo-300 dark:hover:bg-indigo-500/20"><x-icon name="arrow-up-tray" class="size-4" /> Загрузить {{ mb_strtolower($this->sourceFileTitle) }}</button>
                            @else
                                <button type="button" @click="document.getElementById('audio-prompt').focus(); document.getElementById('audio-prompt').scrollIntoView({ block: 'center', behavior: 'smooth' })" class="mt-6 inline-flex items-center gap-2 rounded-xl bg-indigo-50 px-4 py-2.5 text-sm font-medium text-indigo-600 transition hover:bg-indigo-100 focus-visible:outline-2 focus-visible:outline-indigo-500 dark:bg-indigo-500/10 dark:text-indigo-300 dark:hover:bg-indigo-500/20"><x-icon name="pencil-square" class="size-4" /> Написать текст</button>
                            @endif
                        </div>
                    @endforelse
                </div>

                @if ($this->generations->hasPages())
                    <div class="mt-5 border-t border-zinc-100 pt-4 dark:border-zinc-800">
                        {{ $this->generations->links() }}
                    </div>
                @endif
            </section>
            <p class="px-2 text-xs leading-relaxed text-zinc-500 dark:text-zinc-400">Можно закрыть вкладку — результат сохранится в истории. Файлы доступны всем, у кого есть ссылка: не используйте конфиденциальные записи.</p>
        </div>
    </div>

    {{-- Закрытие уже закрытой карточки лишний запрос не шлёт: после удаления генерации страница уходит в раздел, и снимок компонента с прежним адресом туда бы не доехал. --}}
    <x-modal id="audio-generation-modal" wire="showGeneration" size="3xl" center scrollable blur x-on:close="$wire.generationId && $wire.closeGeneration()">
        <x-slot:title>
            <span class="block py-1 text-base font-semibold text-zinc-900 dark:text-zinc-100">{{ $generationId === null ? 'Детали записи' : 'Генерация №'.$generationId }}</span>
            @if ($this->selectedGeneration !== null)
                <span class="block pb-1 text-xs font-normal leading-relaxed text-zinc-500 dark:text-zinc-400">
                    {{ $this->selectedGeneration->created_at?->timezone('Europe/Moscow')->format('d.m.Y H:i') }} МСК ·
                    {{ $this->selectedGeneration->audioModel->displayName() }} · {{ $this->selectedGeneration->kind->label() }}@if ($this->selectedGeneration->audioModel->operation !== null) · {{ $this->selectedGeneration->audioModel->operation->label() }}@endif
                </span>
            @endif
        </x-slot:title>
        @if ($this->selectedGeneration !== null)
            @php($generation = $this->selectedGeneration)
            <div class="space-y-5">
                <div class="flex flex-wrap items-center gap-2">
                    <x-badge :text="$generation->status->label()" :color="$generation->status === \App\Enums\MediaGenerationStatus::Failed ? 'red' : 'indigo'" light round />
                    @if ($generation->duration_seconds !== null)
                        <x-badge :text="$generation->duration_seconds.' с'" color="zinc" light round />
                    @endif
                    <span class="text-sm text-slate-600 dark:text-zinc-400">
                        {{ $generation->charged_amount !== null ? 'Списано '.\App\Support\Money::format($generation->charged_amount) : ($generation->isHoldReturned() ? 'Возвращено ' : 'Удержано ').\App\Support\Money::format($generation->held_amount) }}
                    </span>
                </div>

                @if ($generation->failure_reason !== null)
                    <x-alert :text="$generation->failure_reason->label().'. Удержание возвращено полностью.'" icon="exclamation-triangle" color="red" light />
                @endif

                @if ($generation->resultAudio() !== null)
                    <audio src="{{ $generation->resultAudio()?->getUrl() }}" controls preload="metadata" aria-label="Результат генерации" class="w-full"></audio>
                @endif

                @if ($generation->hasTracks())
                    <div class="space-y-3">
                        <p class="text-xs font-semibold tracking-wide text-slate-500 uppercase dark:text-zinc-400">Дорожки</p>
                        @foreach ($generation->resultTracks() as $track)
                            <div wire:key="modal-track-{{ $track->id }}" class="space-y-1">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="text-sm font-medium">{{ $track->name }}</p>
                                    <a href="{{ $track->getUrl() }}" download class="text-xs font-medium text-indigo-600 underline-offset-2 transition hover:underline focus-visible:outline-2 focus-visible:outline-indigo-500 dark:text-indigo-400">Скачать</a>
                                </div>
                                <audio src="{{ $track->getUrl() }}" controls preload="none" aria-label="Дорожка «{{ $track->name }}»" class="w-full"></audio>
                            </div>
                        @endforeach
                    </div>
                @endif

                @if ($generation->hasTranscript())
                    <div x-data="{ copied: false }">
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-xs font-semibold tracking-wide text-slate-500 uppercase dark:text-zinc-400">Текст из записи</p>
                            <button type="button" x-on:click="navigator.clipboard.writeText($refs.modalTranscript.textContent.trim()).then(() => { copied = true; setTimeout(() => copied = false, 2000) })" class="inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-xs font-medium text-zinc-600 transition hover:text-indigo-600 focus-visible:outline-2 focus-visible:outline-indigo-500 dark:text-zinc-300 dark:hover:text-indigo-400">
                                <x-icon name="clipboard-document" class="size-3.5" /> <span x-text="copied ? 'Скопировано' : 'Копировать'">Копировать</span>
                            </button>
                        </div>
                        <p x-ref="modalTranscript" class="mt-2 whitespace-pre-line text-sm leading-relaxed text-slate-700 dark:text-zinc-300">{{ $generation->transcript }}</p>
                    </div>
                @endif

                @if ($generation->sourceAudio() !== null)
                    <div>
                        <p class="text-xs font-semibold tracking-wide text-slate-500 uppercase dark:text-zinc-400">Исходный файл</p>
                        @if ($generation->audioModel->source_file_kind?->isVideo())
                            <video src="{{ $generation->sourceAudio()?->getUrl() }}" controls preload="metadata" aria-label="Исходный ролик" class="mt-2 w-full rounded-xl"></video>
                        @else
                            <audio src="{{ $generation->sourceAudio()?->getUrl() }}" controls preload="metadata" aria-label="Исходная запись" class="mt-2 w-full"></audio>
                        @endif
                    </div>
                @endif

                @if ($generation->prompt !== '')
                    <div>
                        <p class="text-xs font-semibold tracking-wide text-slate-500 uppercase dark:text-zinc-400">{{ $generation->kind->promptLabel() }}</p>
                        <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-slate-700 dark:text-zinc-300">{{ $generation->prompt }}</p>
                    </div>
                @endif

                @if ($generation->lyrics !== null)
                    <div>
                        <p class="text-xs font-semibold tracking-wide text-slate-500 uppercase dark:text-zinc-400">Текст песни</p>
                        <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-slate-700 dark:text-zinc-300">{{ $generation->lyrics }}</p>
                    </div>
                @endif

                @if ($generation->audioVoice !== null)
                    <div>
                        <p class="text-xs font-semibold tracking-wide text-slate-500 uppercase dark:text-zinc-400">Голос</p>
                        <p class="mt-2 text-sm text-slate-700 dark:text-zinc-300">{{ $generation->audioVoice->displayName() }}</p>
                    </div>
                @endif
            </div>
            <x-slot:footer>
                <div class="flex w-full min-w-0 flex-wrap items-center justify-between gap-4">
                    <div role="group" aria-label="Удаление генерации">
                        <x-button wire:click="deleteGeneration({{ $generation->id }})" wire:confirm="Удалить генерацию? Файлы будут удалены, списание останется в истории." text="Удалить" icon="trash" round="xl" outline color="red" class="min-h-10 border-red-200! text-red-600! dark:border-red-400/30! dark:text-red-300! dark:[&_svg]:text-red-300! dark:hover:bg-red-500/10!" />
                    </div>
                    <div class="ml-auto flex flex-wrap items-center justify-end gap-2" role="group" aria-label="Действия с записью">
                        @if ($generation->resultAudio() !== null)
                            <x-button :href="$generation->resultAudio()?->getUrl()" download target="_blank" text="Скачать" icon="arrow-down-tray" round="xl" outline color="zinc" class="min-h-10 border-zinc-300! dark:border-zinc-600! dark:text-zinc-200! dark:[&_svg]:text-zinc-200! dark:hover:bg-zinc-700!" />
                        @endif
                        @if ($generation->isCancellable())
                            <x-button wire:click="cancelGeneration({{ $generation->id }})" text="Отменить" icon="x-circle" round="xl" outline color="zinc" class="min-h-10 dark:border-zinc-600! dark:text-zinc-200! dark:[&_svg]:text-zinc-200!" />
                        @endif
                        <x-button wire:click="closeGeneration" text="Закрыть" round="xl" outline color="zinc" class="min-h-10 border-zinc-300! dark:border-zinc-600! dark:text-zinc-200! dark:hover:bg-zinc-700!" />
                    </div>
                </div>
            </x-slot:footer>
        @endif
    </x-modal>
</div>
