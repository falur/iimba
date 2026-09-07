<div @if ($this->hasPendingGenerations) wire:poll.5s @endif class="mx-auto max-w-6xl space-y-6">
    <x-button class="dark:text-zinc-300! dark:[&_svg]:text-zinc-300! dark:hover:bg-zinc-800!" :href="route('app')" wire:navigate text="Личный кабинет" icon="arrow-left" flat color="zinc" />

    <div>
        <h1 class="text-3xl font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">Изображения</h1>
        <p class="mt-3 text-sm text-zinc-600 dark:text-zinc-400">
            Создайте изображение по описанию или измените готовое. Цена примерная: точная сумма спишется по результату.
        </p>
    </div>

    <div class="grid gap-6 lg:grid-cols-[380px_1fr]">
        <x-card round="2xl" bordered paddingless>
            <div class="space-y-6 p-5 sm:p-6">
                <div class="grid grid-cols-2 gap-2">
                    @foreach (\App\Enums\ImageGenerationMode::cases() as $availableMode)
                        <x-button
                            wire:key="mode-{{ $availableMode->value }}"
                            wire:click="setMode('{{ $availableMode->value }}')"
                            :text="$availableMode->label()"
                            round="xl"
                            :color="$mode === $availableMode->value ? 'indigo' : 'zinc'"
                            :flat="$mode !== $availableMode->value"
                            sm
                        />
                    @endforeach
                </div>

                <div class="space-y-3">
                    <p class="text-sm font-semibold text-slate-900 dark:text-zinc-100">Модель</p>
                    @forelse ($this->models as $model)
                        <label
                            wire:key="image-model-{{ $model->id }}"
                            @class([
                                'flex cursor-pointer gap-3 rounded-2xl border px-4 py-3 transition',
                                'border-indigo-300 dark:border-indigo-500 bg-indigo-50/70 dark:bg-indigo-500/15' => $imageModelId === $model->id,
                                'border-zinc-200 dark:border-zinc-700 hover:border-indigo-200 dark:hover:border-indigo-700' => $imageModelId !== $model->id,
                            ])
                        >
                            <x-radio wire:click="selectModel({{ $model->id }})" :checked="$imageModelId === $model->id" :aria-label="$model->name" class="mt-1" />
                            <span class="min-w-0">
                                <span class="block text-sm font-semibold text-slate-900 dark:text-zinc-100">{{ $model->name }}</span>
                                @if ($model->description !== null)
                                    <span class="mt-1 block text-xs leading-relaxed text-slate-500 dark:text-zinc-400">{{ $model->description }}</span>
                                @endif
                                <span class="mt-2 block text-xs text-slate-600 dark:text-zinc-400">
                                    примерно {{ \App\Support\Money::format($model->estimatedPrice) }} за генерацию
                                </span>
                            </span>
                        </label>
                    @empty
                        <p class="rounded-2xl border border-dashed border-zinc-200 px-4 py-6 text-center text-sm text-slate-500 dark:border-zinc-700 dark:text-zinc-400">
                            Для этого режима пока нет доступных моделей.
                        </p>
                    @endforelse
                    <x-error property="imageModelId" />
                </div>

                @if ($mode === \App\Enums\ImageGenerationMode::ImageEdit->value)
                    <div class="space-y-2">
                        <p class="text-sm font-semibold text-slate-900 dark:text-zinc-100">Исходное изображение</p>
                        @if ($sourceGenerationId !== null)
                            <div class="flex items-center justify-between gap-3 rounded-2xl border border-zinc-200 px-4 py-3 dark:border-zinc-700">
                                <span class="text-xs text-slate-600 dark:text-zinc-400">Результат генерации №{{ $sourceGenerationId }}</span>
                                <x-button wire:click="$set('sourceGenerationId', null)" text="Убрать" flat color="zinc" sm />
                            </div>
                        @else
                            <input
                                type="file"
                                wire:model="sourceFile"
                                accept="image/jpeg,image/png,image/webp"
                                aria-label="Исходное изображение"
                                class="block w-full rounded-2xl border border-zinc-200 px-4 py-3 text-sm text-slate-600 dark:border-zinc-700 dark:text-zinc-400"
                            >
                            <p class="text-xs text-slate-500 dark:text-zinc-400">JPEG, PNG или WebP до 20 МБ. Можно взять готовый результат из истории.</p>
                        @endif
                        <x-error property="sourceFile" />
                        <x-error property="sourceGenerationId" />
                    </div>
                @endif

                <div>
                    <x-textarea wire:model.live.debounce.750ms="prompt" label="Промпт" rows="4" placeholder="Опишите, что нужно получить" />
                    <x-error property="prompt" class="mt-2" />
                </div>

                @if ($this->selectedModel !== null)
                    <div class="space-y-4 [&_label]:mb-2">
                        @foreach ($this->selectedModel->parameters as $parameter)
                            <x-select.styled
                                wire:key="parameter-{{ $parameter->name->value }}"
                                wire:model.live="parameterValues.{{ $parameter->name->value }}"
                                :label="$parameter->name->label()"
                                :options="collect($parameter->values)->map(fn (string $value): array => ['label' => $value, 'value' => $value])->all()"
                                select="label:label|value:value"
                            />
                        @endforeach

                        @if ($this->resultSize !== null && $this->selectedModel->parameter(\App\Enums\ImageParameter::ImageSize) !== null)
                            <p class="text-xs text-slate-500 dark:text-zinc-400">
                                Размер результата: {{ $this->resultSize->width }} × {{ $this->resultSize->height }}
                            </p>
                        @endif

                        @if ($this->selectedModel->supportsMultipleImages())
                            <x-select.styled
                                wire:model.live="imagesCount"
                                label="Количество изображений"
                                :options="collect(range(1, $this->selectedModel->max_images))->map(fn (int $count): array => ['label' => (string) $count, 'value' => $count])->all()"
                                select="label:label|value:value"
                            />
                        @endif
                        <x-error property="imagesCount" />
                    </div>
                @endif

                <div class="flex items-center justify-between gap-3 border-t border-zinc-100 pt-5 dark:border-zinc-800">
                    <div>
                        <p class="text-xs text-slate-500 dark:text-zinc-400">Примерная цена</p>
                        <p class="text-lg font-semibold text-slate-900 dark:text-zinc-100">
                            {{ $this->estimatedPrice === null ? '—' : \App\Support\Money::format($this->estimatedPrice) }}
                        </p>
                    </div>
                    <x-button wire:click="startGeneration" loading="startGeneration" text="Создать" icon="sparkles" round="xl" :disabled="$this->selectedModel === null" />
                </div>
            </div>
        </x-card>

        <div class="space-y-6">
            @if ($this->selectedGeneration !== null)
                @php($generation = $this->selectedGeneration)
                <x-card round="2xl" bordered paddingless>
                    <div class="space-y-5 p-5 sm:p-6">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h2 class="text-lg font-semibold text-slate-900 dark:text-zinc-100">Генерация №{{ $generation->id }}</h2>
                                <p class="mt-1 text-xs text-slate-500 dark:text-zinc-400">
                                    {{ $generation->created_at?->timezone('Europe/Moscow')->format('d.m.Y H:i') }} МСК ·
                                    {{ $generation->imageModel->displayName() }} · {{ $generation->mode->label() }}
                                </p>
                            </div>
                            <x-button wire:click="closeGeneration" icon="x-mark" aria-label="Закрыть детали" flat color="zinc" sm />
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <x-badge :text="$generation->status->label()" :color="$generation->status === \App\Enums\ImageGenerationStatus::Failed ? 'red' : 'indigo'" light round />
                            <span class="text-sm text-slate-600 dark:text-zinc-400">
                                {{ $generation->charged_amount === null ? 'Удержано '.\App\Support\Money::format($generation->held_amount) : 'Списано '.\App\Support\Money::format($generation->charged_amount) }}
                            </span>
                        </div>

                        @if ($generation->failure_reason !== null)
                            <x-alert :text="$generation->failure_reason->label().'. Удержание возвращено полностью.'" icon="exclamation-triangle" color="red" light />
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

                        @if ($generation->sourceImage() !== null)
                            <div>
                                <p class="text-xs font-semibold tracking-wide text-slate-500 uppercase dark:text-zinc-400">Исходное изображение</p>
                                <img src="{{ $generation->sourceImage()?->getUrl() }}" alt="Исходное изображение генерации" class="mt-2 max-h-64 rounded-2xl border border-zinc-200 dark:border-zinc-700">
                            </div>
                        @endif

                        @if ($generation->resultImages()->isNotEmpty())
                            <div class="grid gap-4 sm:grid-cols-2">
                                @foreach ($generation->resultImages() as $image)
                                    <div wire:key="result-{{ $image->getKey() }}" class="space-y-2">
                                        <img src="{{ $image->getUrl() }}" alt="Результат генерации" class="w-full rounded-2xl border border-zinc-200 dark:border-zinc-700">
                                        <x-button :href="$image->getUrl()" download target="_blank" text="Скачать" icon="arrow-down-tray" flat color="zinc" sm />
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        <div class="flex flex-wrap gap-2 border-t border-zinc-100 pt-4 dark:border-zinc-800">
                            @if ($generation->isReusableAsSource())
                                <x-button wire:click="reuseGeneration({{ $generation->id }})" text="Отправить на изменение" icon="pencil-square" round="xl" sm />
                            @endif
                            @if ($generation->isCancellable())
                                <x-button wire:click="cancelGeneration({{ $generation->id }})" text="Отменить" icon="x-circle" color="zinc" flat sm />
                            @endif
                            <x-button wire:click="deleteGeneration({{ $generation->id }})" wire:confirm="Удалить генерацию? Файлы будут удалены, списание останется в истории." text="Удалить" icon="trash" color="red" flat sm />
                        </div>
                    </div>
                </x-card>
            @endif

            <x-card round="2xl" bordered paddingless>
                <div class="p-5 sm:p-6">
                    <h2 class="text-lg font-semibold text-slate-900 dark:text-zinc-100">История генераций</h2>
                    <p class="mt-1 text-xs text-slate-500 dark:text-zinc-400">Свежие сверху. Результат доходит, даже если закрыть вкладку.</p>

                    <div class="mt-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        @forelse ($this->generations as $generation)
                            <div wire:key="generation-{{ $generation->id }}" class="flex flex-col gap-3 rounded-2xl border border-zinc-200 p-4 dark:border-zinc-700">
                                <div class="flex items-center justify-between gap-2">
                                    <x-badge :text="$generation->status->label()" :color="$generation->status === \App\Enums\ImageGenerationStatus::Failed ? 'red' : 'indigo'" light round />
                                    <span class="text-[11px] text-slate-500 dark:text-zinc-400">{{ $generation->created_at?->format('d.m H:i') }}</span>
                                </div>

                                @php($preview = $generation->resultImages()->first())
                                @if ($preview !== null)
                                    <img src="{{ $preview->getUrl() }}" alt="Превью генерации" class="aspect-square w-full rounded-xl object-cover">
                                @else
                                    <div class="flex aspect-square w-full items-center justify-center rounded-xl bg-zinc-100 text-zinc-400 dark:bg-zinc-800">
                                        <x-icon name="photo" class="size-8" />
                                    </div>
                                @endif

                                <p class="line-clamp-2 text-xs leading-relaxed text-slate-600 dark:text-zinc-400">{{ $generation->prompt }}</p>

                                <div class="mt-auto flex flex-wrap gap-2">
                                    <x-button wire:click="openGeneration({{ $generation->id }})" text="Детали" flat color="zinc" sm />
                                    @if ($generation->isCancellable())
                                        <x-button wire:click="cancelGeneration({{ $generation->id }})" text="Отменить" flat color="zinc" sm />
                                    @endif
                                </div>
                            </div>
                        @empty
                            <p class="col-span-full py-12 text-center text-sm text-slate-500 dark:text-zinc-400">
                                Здесь появятся ваши изображения. Начните с описания в форме слева.
                            </p>
                        @endforelse
                    </div>
                </div>
            </x-card>
        </div>
    </div>
</div>
