<div @if ($this->hasPendingGenerations) wire:poll.5s @endif class="video-studio mx-auto w-full max-w-[1480px] pb-20 lg:pb-0" x-data
    x-on:video-generation-started.window="$nextTick(() => {
        const generation = document.getElementById('video-generation-' + $event.detail.generationId);
        if (generation) {
            generation.focus({ preventScroll: true });
            generation.scrollIntoView({ block: 'start', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' });
        }
    })"
    x-on:video-source-selected.window="$nextTick(() => {
        $refs.videoPrompt.focus({ preventScroll: true });
        $refs.generationForm.scrollIntoView({ block: 'start', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' });
    })"
>
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2 lg:mb-7">
        <div class="flex items-center gap-2 lg:block">
            <div class="flex items-center gap-3">
                <span class="hidden size-11 items-center justify-center rounded-2xl bg-indigo-600 lg:flex text-white shadow-lg shadow-indigo-500/20"><x-icon name="film" class="size-6" /></span>
                <div>
                    <h1 class="text-lg font-semibold tracking-tight lg:text-3xl">Видео</h1>
                    <p class="mt-1 hidden text-sm text-zinc-500 lg:block dark:text-zinc-400">Ваши идеи в движении.</p>
                </div>
            </div>
        </div>
        <div class="flex shrink-0 items-center gap-2">
            <a href="#video-gallery" x-on:click.prevent="$refs.generationHistory.focus({ preventScroll: true }); $refs.generationHistory.scrollIntoView({ block: 'start', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' })" class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border border-zinc-200 px-3 py-2 text-xs font-medium text-zinc-700 transition hover:bg-zinc-100 focus-visible:outline-2 focus-visible:outline-indigo-400 dark:border-zinc-700 dark:text-zinc-200 dark:hover:bg-zinc-800 sm:text-sm">
                <x-icon name="clock" class="size-4" />
                История
            </a>
        </div>
    </div>

    <div class="grid items-start gap-6 lg:grid-cols-[360px_minmax(0,1fr)] xl:grid-cols-[400px_minmax(0,1fr)]">
        <section x-ref="generationForm" tabindex="-1" aria-label="Настройки генерации" class="scroll-mt-6 outline-none min-w-0 rounded-3xl border border-zinc-200/80 bg-white shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
            <div class="space-y-4 p-4 lg:space-y-6 lg:p-6">
                <div class="grid grid-cols-3 gap-1 rounded-xl bg-zinc-100 p-1 dark:bg-zinc-950" aria-label="Режим генерации">
                    @foreach (\App\Enums\VideoGenerationMode::cases() as $availableMode)
                        <button type="button" wire:key="mode-{{ $availableMode->value }}" wire:click="setMode('{{ $availableMode->value }}')" aria-pressed="{{ $mode === $availableMode->value ? 'true' : 'false' }}"
                            @class(['rounded-lg px-2 py-2.5 text-xs font-medium transition focus-visible:outline-2 focus-visible:outline-indigo-500 sm:text-sm', 'bg-white text-indigo-600 shadow-sm dark:bg-zinc-800 dark:text-indigo-300' => $mode === $availableMode->value, 'text-zinc-500 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white' => $mode !== $availableMode->value])>
                            {{ $availableMode->label() }}
                        </button>
                    @endforeach
                </div>

                <div class="space-y-2" x-data="{ expanded: false }" @click.outside="expanded = false" @keydown.escape.stop="expanded = false">
                    <p id="video-model-label" class="text-sm font-semibold">Модель</p>
                    <button type="button" @click="expanded = !expanded" :aria-expanded="expanded" aria-controls="video-model-list" aria-labelledby="video-model-label video-model-current" class="flex w-full items-center gap-3 rounded-xl border border-zinc-200 p-3 text-left transition hover:border-indigo-400 focus-visible:outline-2 focus-visible:outline-indigo-500 dark:border-zinc-700">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-teal-50 text-teal-600 dark:bg-teal-500/10 dark:text-teal-400"><x-icon name="film" class="size-5" /></span>
                        <span id="video-model-current" class="min-w-0 flex-1 break-words text-sm font-medium">{{ $this->selectedModel?->displayName() ?? 'Выберите модель' }}</span>
                        <x-icon name="chevron-down" class="size-4 shrink-0 text-zinc-400" />
                    </button>
                    <div id="video-model-list" x-show="expanded" x-cloak class="max-h-72 space-y-2 overflow-y-auto overscroll-contain rounded-xl border border-zinc-200 p-2 dark:border-zinc-700">
                        @forelse ($this->models as $model)
                            <button type="button" wire:key="video-model-{{ $model->id }}" wire:click="selectModel({{ $model->id }})" @click="expanded = false" aria-pressed="{{ $videoModelId === $model->id ? 'true' : 'false' }}"
                                @class(['w-full rounded-lg p-3 text-left transition focus-visible:outline-2 focus-visible:outline-indigo-500', 'bg-indigo-50 dark:bg-indigo-500/15' => $videoModelId === $model->id, 'hover:bg-zinc-50 dark:hover:bg-zinc-800' => $videoModelId !== $model->id])>
                                <span class="block text-sm font-semibold">{{ $model->name }}</span>
                                @if ($model->description !== null)
                                    <span class="mt-1 block text-xs leading-relaxed text-zinc-500 dark:text-zinc-400">{{ $model->description }}</span>
                                @endif
                                <span class="mt-2 block text-xs font-medium text-indigo-600 dark:text-indigo-400">
                                    примерно {{ \App\Support\Money::format($model->estimatedPrice) }}
                                    {{ $model->offersDuration ? 'за ролик '.$model->estimatedDurationSeconds.' с' : 'за секунду ролика' }}
                                </span>
                            </button>
                        @empty
                            <p class="p-3 text-sm text-zinc-500 dark:text-zinc-400">Для этого режима пока нет доступных моделей.</p>
                        @endforelse
                    </div>
                    @if ($this->selectedModel?->displayDescription() !== null)
                        <p class="text-xs leading-relaxed text-zinc-500 dark:text-zinc-400">{{ $this->selectedModel->displayDescription() }}</p>
                    @endif
                    <x-error property="videoModelId" />
                </div>

                @if ($this->selectedMode->requiresSourceFile())
                    @php($needsVideo = $this->selectedMode->requiresSourceVideo())
                    <div wire:key="video-source-{{ $mode }}" class="space-y-3">
                        <p class="text-sm font-semibold text-slate-900 dark:text-zinc-100">{{ $needsVideo ? 'Исходный ролик' : 'Исходное изображение' }}</p>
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
                            <input x-ref="sourceInput" id="video-source" type="file" wire:model="sourceFile" accept="{{ $needsVideo ? 'video/mp4,video/webm' : 'image/jpeg,image/png,image/webp' }}" aria-label="{{ $needsVideo ? 'Исходный ролик' : 'Исходное изображение' }}" class="sr-only" :disabled="uploading">
                            @if ($needsVideo && $this->sourcePreviewUrl !== null)
                                <video wire:key="source-preview-{{ $sourceFile?->getFilename() ?? $sourceGenerationId }}" src="{{ $this->sourcePreviewUrl }}" aria-label="Выбранный исходный ролик" controls playsinline preload="metadata" class="mb-3 max-h-56 w-full rounded-xl"></video>
                            @endif
                            <button type="button" x-on:click="$refs.sourceInput.click()" :disabled="uploading" class="flex w-full flex-col items-center gap-3 rounded-xl text-center focus-visible:outline-2 focus-visible:outline-indigo-500 disabled:cursor-wait">
                                @if ($this->sourcePreviewUrl !== null)
                                    @unless ($needsVideo)
                                        <img src="{{ $this->sourcePreviewUrl }}" alt="Выбранное исходное изображение" class="max-h-56 w-full rounded-xl object-contain">
                                    @endunless
                                    <span class="text-sm font-medium text-indigo-600 dark:text-indigo-400">Заменить файл</span>
                                @else
                                    <span class="flex size-12 items-center justify-center rounded-2xl bg-indigo-500/10 text-indigo-600 dark:text-indigo-400"><x-icon name="photo" class="size-6" /></span>
                                    <span class="text-sm font-medium text-slate-700 dark:text-zinc-200">Перетащите {{ $needsVideo ? 'видео' : 'изображение' }} сюда</span>
                                    <span class="text-xs text-indigo-600 dark:text-indigo-400">или нажмите, чтобы выбрать файл</span>
                                @endif
                            </button>
                            @if ($sourceFile !== null || $sourceGenerationId !== null)
                                <div class="mt-3 flex min-w-0 items-center justify-between gap-3">
                                    <span class="min-w-0 break-all text-xs text-slate-500 dark:text-zinc-400">{{ $sourceFile?->getClientOriginalName() ?? 'Результат генерации №'.$sourceGenerationId }}</span>
                                    <button type="button" wire:click="clearSource" x-on:click="$refs.sourceInput.value = ''; uploadFailed = false" :disabled="uploading" class="shrink-0 rounded-lg px-2 py-1 text-xs text-slate-600 hover:text-indigo-600 focus-visible:outline-2 focus-visible:outline-indigo-500 disabled:opacity-50 dark:text-zinc-300">Убрать</button>
                                </div>
                            @endif
                            <p x-cloak x-show="uploading" role="status" class="mt-3 text-xs text-indigo-600 dark:text-indigo-400">Загружаем файл…</p>
                            <p x-cloak x-show="uploadFailed" role="alert" class="mt-3 text-xs text-red-600 dark:text-red-400">Не удалось загрузить файл. Попробуйте ещё раз.</p>
                        </div>
                        <p class="text-xs text-slate-500 dark:text-zinc-400">{{ $needsVideo ? 'MP4 или WebM до 100 МБ.' : 'JPEG, PNG или WebP до 20 МБ.' }} Можно взять готовый результат из истории.</p>
                        @if (count($this->sourceOptions) > 0)
                            <div class="grid grid-cols-4 gap-2">
                                @foreach ($this->sourceOptions as $option)
                                    <button type="button" wire:key="source-{{ $mode }}-{{ $option->generationId }}" wire:click="selectSource({{ $option->generationId }})" aria-label="{{ $option->label }}" class="aspect-square overflow-hidden rounded-lg border border-zinc-200 transition hover:border-indigo-400 focus-visible:outline-2 focus-visible:outline-indigo-500 dark:border-zinc-700">
                                        @if ($option->isVideo)
                                            <video src="{{ $option->url }}" preload="metadata" muted playsinline class="size-full object-cover"></video>
                                        @else
                                            <img src="{{ $option->url }}" alt="{{ $option->label }}" loading="lazy" class="size-full object-cover">
                                        @endif
                                    </button>
                                @endforeach
                            </div>
                        @endif
                        <x-error property="sourceFile" />
                        <x-error property="sourceGenerationId" />
                    </div>
                @endif

                <div class="space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <label for="video-prompt" class="text-sm font-semibold">Промпт</label>
                        <span class="text-xs text-zinc-400">Опишите вашу идею</span>
                    </div>
                    <textarea x-ref="videoPrompt" id="video-prompt" wire:model.live.debounce.750ms="prompt" rows="6" maxlength="4000" placeholder="Что должно происходить в кадре? Опишите движение, план, свет и настроение…" class="block w-full resize-y rounded-xl border border-zinc-200 bg-zinc-50/60 p-4 text-sm leading-relaxed placeholder:text-zinc-400 focus:border-indigo-400 focus:outline-2 focus:outline-indigo-500/20 dark:border-zinc-700 dark:bg-zinc-950/50 dark:placeholder:text-zinc-500"></textarea>
                    <p class="text-xs leading-relaxed text-zinc-500 dark:text-zinc-400">Чем точнее описание, тем ближе результат к вашей задумке.</p>
                    <x-error property="prompt" />
                </div>

                @if ($this->selectedModel !== null)
                    <div wire:key="video-parameters-{{ $videoModelId }}" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2 [&_label]:mb-2">
                        @foreach ($this->selectedModel->parameters as $parameter)
                            <x-select.styled
                                wire:key="parameter-{{ $videoModelId }}-{{ $parameter->name->value }}"
                                required
                                wire:model.live="parameterValues.{{ $parameter->name->value }}"
                                :label="$parameter->name->label()"
                                :options="collect($parameter->values)->map(fn (string $value): array => ['label' => $value === 'true' ? 'Со звуком' : ($value === 'false' ? 'Без звука' : $value), 'value' => $value])->all()"
                                select="label:label|value:value"
                            />
                        @endforeach
                    </div>

                    @if ($this->selectedModel->parameter(\App\Enums\VideoParameter::Duration) === null)
                        <p class="text-xs text-slate-500 dark:text-zinc-400">
                            @if ($this->durationSeconds !== null)
                                Длительность результата: {{ $this->durationSeconds }} с — как у исходного ролика.
                            @else
                                Длительность станет известна после загрузки исходного ролика: результат выйдет той же длины.
                            @endif
                        </p>
                    @endif
                @endif

                <div aria-label="Запуск генерации" class="m-0! fixed inset-x-0 bottom-[calc(3rem+max(0.25rem,env(safe-area-inset-bottom)))] z-30 grid grid-cols-[auto_minmax(0,1fr)] items-center gap-3 border-t border-zinc-200 bg-white/95 px-4 py-2 backdrop-blur-xl lg:static lg:grid-cols-1 lg:gap-4 lg:border-zinc-100 lg:bg-transparent lg:p-0 lg:pt-5 lg:backdrop-blur-none dark:border-zinc-700 dark:bg-zinc-900/95 lg:dark:border-zinc-800 lg:dark:bg-transparent">
                    <div class="flex flex-col gap-0.5 lg:flex-row lg:items-center lg:justify-between lg:gap-3" aria-live="polite">
                        <span class="text-[10px] text-zinc-500 lg:text-sm dark:text-zinc-400">Примерная цена</span>
                        <span class="whitespace-nowrap text-base font-semibold tracking-tight lg:text-xl">{{ $this->estimatedPrice === null ? '—' : \App\Support\Money::format($this->estimatedPrice) }}</span>
                    </div>
                    <x-generation-submit
                        label="Создать видео"
                        :required="['prompt' => 'Введите промпт', ...($this->selectedModel?->parameters->toCollection()->mapWithKeys(fn ($parameter) => ['parameterValues.'.$parameter->name->value => 'Выберите: '.$parameter->name->label()])->all() ?? [])]"
                        :source-required="$this->selectedMode->requiresSourceFile()"
                        :unavailable="$this->selectedModel === null"
                        targets="startGeneration,sourceFile,selectModel,setMode,parameterValues,prompt,clearSource,selectSource"
                    />
                </div>
                <p class="text-center text-xs leading-relaxed text-zinc-500 dark:text-zinc-400">Точная сумма спишется по результату.<br>При ошибке удержание вернётся на баланс.</p>
            </div>
        </section>

        <div id="video-gallery" x-ref="generationHistory" tabindex="-1" class="min-w-0 scroll-mt-6 space-y-6">
            <section aria-labelledby="video-gallery-title" class="min-h-[580px] rounded-3xl border border-zinc-200/80 bg-white p-5 shadow-sm sm:p-6 dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-100 pb-5 dark:border-zinc-800">
                    <div>
                        <h2 id="video-gallery-title" class="text-lg font-semibold tracking-tight">История генераций</h2>
                        <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">Все ваши идеи, приведённые в движение</p>
                    </div>
                    @if ($this->hasPendingGenerations)
                        <span role="status" class="inline-flex items-center gap-2 text-xs text-indigo-600 dark:text-indigo-400"><span class="size-2 rounded-full bg-indigo-500 motion-safe:animate-pulse"></span> Генерация в процессе</span>
                    @else
                        <span class="text-xs text-zinc-400">Сначала новые</span>
                    @endif
                </div>

                <div class="mt-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    @forelse ($this->generations as $generation)
                        <article id="video-generation-{{ $generation->id }}" tabindex="-1" aria-label="Генерация №{{ $generation->id }}" wire:key="generation-{{ $generation->id }}" class="group scroll-mt-4 outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 flex min-w-0 flex-col overflow-hidden rounded-2xl border border-zinc-200 transition hover:border-indigo-300 hover:shadow-md dark:border-zinc-800 dark:hover:border-indigo-700">
                            <button type="button" wire:click="openGeneration({{ $generation->id }})" aria-label="Открыть генерацию №{{ $generation->id }}" class="relative block aspect-video w-full overflow-hidden bg-zinc-50 focus-visible:outline-2 focus-visible:outline-indigo-500 dark:bg-zinc-950">
                                @php($preview = $generation->resultVideo())
                                @if ($preview !== null)
                                    <video src="{{ $preview->getUrl() }}" preload="metadata" muted playsinline class="size-full object-cover transition duration-300 motion-safe:group-hover:scale-105"></video>
                                @else
                                    <span class="flex h-full flex-col items-center justify-center gap-3 text-zinc-400 dark:text-zinc-500">
                                        <x-icon :name="$generation->isPending() ? 'sparkles' : ($generation->status === \App\Enums\MediaGenerationStatus::Failed ? 'exclamation-triangle' : 'film')" class="size-9" />
                                        <span class="text-xs">{{ $generation->isPending() ? 'Приводим кадр в движение…' : $generation->status->label() }}</span>
                                    </span>
                                @endif
                                <span class="absolute top-3 left-3 rounded-full bg-white/95 px-2.5 py-1 text-[11px] font-medium text-zinc-700 shadow-sm dark:bg-zinc-900/95 dark:text-zinc-200">{{ $generation->status->label() }}</span>
                                <span class="absolute right-3 bottom-3 rounded-full bg-black/70 px-2 py-0.5 text-[11px] font-medium text-white">{{ $generation->duration_seconds }} с</span>
                            </button>
                            <div class="flex flex-1 flex-col gap-3 p-4">
                                <p class="line-clamp-2 break-words text-sm leading-relaxed text-zinc-700 dark:text-zinc-300">{{ $generation->prompt }}</p>
                                <p class="truncate text-xs text-zinc-400">{{ $generation->videoModel->displayName() }} · {{ $generation->created_at?->timezone('Europe/Moscow')->format('d.m H:i') }} МСК</p>
                                <div class="mt-auto flex items-center justify-between gap-2">
                                    <x-button wire:click="openGeneration({{ $generation->id }})" text="Детали" icon="arrow-up-right" class="dark:text-zinc-300! dark:[&_svg]:text-zinc-300! dark:hover:bg-zinc-800!" flat color="zinc" sm />
                                    @if ($generation->isCancellable())
                                        <x-button wire:click="cancelGeneration({{ $generation->id }})" text="Отменить" class="dark:text-zinc-300! dark:[&_svg]:text-zinc-300! dark:hover:bg-zinc-800!" flat color="zinc" sm />
                                    @endif
                                </div>
                            </div>
                        </article>
                    @empty
                        <div class="col-span-full flex min-h-[450px] flex-col items-center justify-center px-3 py-10 text-center">
                            <div aria-hidden="true" class="relative mb-8 flex h-32 w-44 items-center justify-center">
                                <div class="absolute left-2 top-4 h-24 w-20 -rotate-12 rounded-2xl border border-teal-200 bg-teal-50 dark:border-teal-800 dark:bg-teal-950"></div>
                                <div class="absolute right-2 top-4 h-24 w-20 rotate-12 rounded-2xl border border-indigo-200 bg-indigo-50 dark:border-indigo-800 dark:bg-indigo-950"></div>
                                <div class="relative flex h-28 w-24 items-center justify-center rounded-2xl border border-teal-200 bg-white text-teal-500 shadow-xl shadow-teal-500/10 dark:border-teal-700 dark:bg-zinc-900"><x-icon name="film" class="size-10" /></div>
                            </div>
                            <h3 class="text-xl font-semibold tracking-tight">Идея в движении</h3>
                            <p class="mt-3 max-w-sm text-sm leading-relaxed text-zinc-500 dark:text-zinc-400">Опишите сцену, выберите модель и создайте свой первый ролик.</p>
                            <button type="button" @click="document.getElementById('video-prompt').focus(); document.getElementById('video-prompt').scrollIntoView({ block: 'center', behavior: 'smooth' })" class="mt-6 inline-flex items-center gap-2 rounded-xl bg-indigo-50 px-4 py-2.5 text-sm font-medium text-indigo-600 transition hover:bg-indigo-100 focus-visible:outline-2 focus-visible:outline-indigo-500 dark:bg-indigo-500/10 dark:text-indigo-300 dark:hover:bg-indigo-500/20"><x-icon name="pencil-square" class="size-4" /> Написать промпт</button>
                        </div>
                    @endforelse
                </div>

                @if ($this->generations->hasPages())
                    <div class="mt-5 border-t border-zinc-100 pt-4 dark:border-zinc-800">
                        {{ $this->generations->links() }}
                    </div>
                @endif
            </section>
            <p class="px-2 text-xs leading-relaxed text-zinc-500 dark:text-zinc-400">Можно закрыть вкладку — результат сохранится в истории. Файлы доступны всем, у кого есть ссылка: не используйте конфиденциальные ролики.</p>
        </div>
    </div>

    {{-- Закрытие уже закрытой карточки лишний запрос не шлёт: после удаления генерации страница уходит в раздел, и снимок компонента с прежним адресом туда бы не доехал. --}}
    <x-modal id="video-generation-modal" wire="showGeneration" size="4xl" center scrollable blur x-on:close="$wire.generationId && $wire.closeGeneration()">
        <x-slot:title>
            <span class="block py-1 text-base font-semibold text-zinc-900 dark:text-zinc-100">{{ $generationId === null ? 'Детали ролика' : 'Генерация №'.$generationId }}</span>
            @if ($this->selectedGeneration !== null)
                <span class="block pb-1 text-xs font-normal leading-relaxed text-zinc-500 dark:text-zinc-400">
                    {{ $this->selectedGeneration->created_at?->timezone('Europe/Moscow')->format('d.m.Y H:i') }} МСК ·
                    {{ $this->selectedGeneration->videoModel->displayName() }} · {{ $this->selectedGeneration->mode->label() }}
                </span>
            @endif
        </x-slot:title>
        @if ($this->selectedGeneration !== null)
            @php($generation = $this->selectedGeneration)
            <div class="space-y-5">
                <div class="flex flex-wrap items-center gap-2">
                    <x-badge :text="$generation->status->label()" :color="$generation->status === \App\Enums\MediaGenerationStatus::Failed ? 'red' : 'indigo'" light round />
                    <x-badge :text="$generation->duration_seconds.' с'" color="zinc" light round />
                    <span class="text-sm text-slate-600 dark:text-zinc-400">
                        {{ $generation->charged_amount !== null ? 'Списано '.\App\Support\Money::format($generation->charged_amount) : ($generation->isHoldReturned() ? 'Возвращено ' : 'Удержано ').\App\Support\Money::format($generation->held_amount) }}
                    </span>
                </div>

                @if ($generation->failure_reason !== null)
                    <x-alert :text="$generation->failure_reason->label().'. Удержание возвращено полностью.'" icon="exclamation-triangle" color="red" light />
                @endif

                @if ($generation->resultVideo() !== null)
                    <video src="{{ $generation->resultVideo()?->getUrl() }}" controls preload="metadata" playsinline class="max-h-[60dvh] w-full rounded-2xl border border-zinc-200 bg-black dark:border-zinc-700"></video>
                @endif

                <div>
                    <p class="text-xs font-semibold tracking-wide text-slate-500 uppercase dark:text-zinc-400">Промпт</p>
                    <p class="mt-2 text-sm leading-relaxed text-slate-700 dark:text-zinc-300">{{ $generation->prompt }}</p>
                </div>

                @if (count($generation->parameters) > 0)
                    <div>
                        <p class="text-xs font-semibold tracking-wide text-slate-500 uppercase dark:text-zinc-400">Параметры</p>
                        <ul class="mt-2 space-y-1 text-sm text-slate-700 dark:text-zinc-300">
                            @foreach ($generation->parameters as $parameter)
                                <li wire:key="detail-parameter-{{ $generation->id }}-{{ $parameter->name->value }}">{{ $parameter->name->label() }}: {{ $parameter->value }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($generation->sourceFile() !== null)
                    <div>
                        <p class="text-xs font-semibold tracking-wide text-slate-500 uppercase dark:text-zinc-400">Исходный файл</p>
                        @if ($generation->mode->requiresSourceVideo())
                            <video src="{{ $generation->sourceFile()?->getUrl() }}" controls preload="metadata" playsinline class="mt-2 max-h-64 rounded-2xl border border-zinc-200 bg-black dark:border-zinc-700"></video>
                        @else
                            <img src="{{ $generation->sourceFile()?->getUrl() }}" alt="Исходное изображение генерации" class="mt-2 max-h-64 rounded-2xl border border-zinc-200 dark:border-zinc-700">
                        @endif
                    </div>
                @endif
            </div>
            <x-slot:footer>
                <div class="flex w-full min-w-0 flex-wrap items-center justify-between gap-4">
                    <div role="group" aria-label="Удаление генерации">
                        <x-button wire:click="deleteGeneration({{ $generation->id }})" wire:confirm="Удалить генерацию? Файлы будут удалены, списание останется в истории." text="Удалить" icon="trash" round="xl" outline color="red" class="min-h-10 border-red-200! text-red-600! dark:border-red-400/30! dark:text-red-300! dark:[&_svg]:text-red-300! dark:hover:bg-red-500/10!" />
                    </div>
                    <div class="ml-auto flex flex-wrap items-center justify-end gap-2" role="group" aria-label="Действия с роликом">
                        @if ($generation->isReusableAsSource())
                            <x-button wire:click="reuseGeneration({{ $generation->id }})" text="Отправить на изменение" icon="pencil-square" round="xl" class="min-h-10 shadow-sm" />
                            <x-button wire:click="sendToAudio({{ $generation->id }})" text="Озвучить" icon="musical-note" round="xl" outline color="zinc" class="min-h-10 border-zinc-300! dark:border-zinc-600! dark:text-zinc-200! dark:[&_svg]:text-zinc-200! dark:hover:bg-zinc-700!" />
                        @endif
                        @if ($generation->resultVideo() !== null)
                            <x-button :href="$generation->resultVideo()?->getUrl()" download target="_blank" text="Скачать" icon="arrow-down-tray" round="xl" outline color="zinc" class="min-h-10 border-zinc-300! dark:border-zinc-600! dark:text-zinc-200! dark:[&_svg]:text-zinc-200! dark:hover:bg-zinc-700!" />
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
