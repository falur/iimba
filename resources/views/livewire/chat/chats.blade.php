<div class="relative flex h-full min-h-0" x-data="{ historyOpen: false, search: '' }" x-on:keydown.escape.window="historyOpen = false">
    <x-button
        x-cloak
        x-show="historyOpen"
        x-on:click="historyOpen = false"
        aria-label="Закрыть список чатов"
        flat
        color="zinc"
        class="dark:text-zinc-300! dark:[&_svg]:text-zinc-300! dark:hover:bg-zinc-800! absolute inset-0 z-10 h-full w-full rounded-none! bg-slate-950/20! lg:hidden"
    />
    <aside class="absolute inset-y-0 left-0 z-20 flex w-72 shrink-0 flex-col border-r border-zinc-200 dark:border-zinc-700 bg-slate-50 dark:bg-zinc-950 transition-transform lg:static lg:translate-x-0" :class="historyOpen ? 'translate-x-0 shadow-xl' : '-translate-x-full'">
        <div class="flex items-center justify-between px-5 pt-6 pb-4">
            <h2 class="text-sm font-semibold text-slate-900 dark:text-zinc-100">Мои чаты <span class="ml-1 text-slate-400">{{ $this->chats->count() }}</span></h2>
            <x-button x-on:click="historyOpen = false" icon="x-mark" aria-label="Закрыть историю" flat color="zinc" class="dark:text-zinc-300! dark:[&_svg]:text-zinc-300! dark:hover:bg-zinc-800! size-11 shrink-0 p-2.5! lg:hidden [&_svg]:size-6!" />
        </div>
        <div class="space-y-4 px-4 pb-5">
            <x-button wire:click="openCreation" text="Новый чат" icon="plus" round="xl" class="w-full" />
            <x-input x-model="search" placeholder="Найти чат" aria-label="Найти чат" icon="magnifying-glass" />
        </div>
        <nav aria-label="Список чатов" class="min-h-0 flex-1 space-y-1 overflow-y-auto px-3 pb-4">
            @forelse ($this->chats as $chat)
                <a href="{{ route('chats.show', ['chat' => $chat->id]) }}" wire:navigate wire:key="chat-{{ $chat->id }}"
                    x-show="$el.textContent.toLowerCase().includes(search.toLowerCase())"
                    @if ($this->selectedChat?->is($chat)) aria-current="page" @endif
                    @class(['group block rounded-xl px-3 py-3 transition focus-visible:outline-2 focus-visible:outline-indigo-500', 'bg-indigo-100/70 dark:bg-indigo-500/20 text-indigo-950 dark:text-indigo-200' => $this->selectedChat?->is($chat), 'text-slate-700 dark:text-zinc-300 hover:bg-zinc-200/50 dark:hover:bg-zinc-800' => ! $this->selectedChat?->is($chat)])>
                    <span class="block truncate text-sm font-medium">{{ $chat->title }}</span>
                    <span class="mt-1.5 flex items-center justify-between gap-2 text-[11px] text-slate-500 dark:text-zinc-400">
                        <span class="truncate">{{ $chat->chatModel->displayName() }}</span>
                        <span class="shrink-0">{{ ($chat->last_message_at ?? $chat->created_at)->format('d.m') }}</span>
                    </span>
                </a>
            @empty
                <p class="px-3 py-8 text-center text-sm leading-6 text-slate-500 dark:text-zinc-400">Здесь появятся ваши диалоги.<br>Начните с нового чата.</p>
            @endforelse
        </nav>
        <div class="border-t border-zinc-200 dark:border-zinc-700 px-5 py-4">
            <a href="{{ route('app') }}" wire:navigate class="flex items-center gap-2 text-xs text-slate-500 dark:text-zinc-400 transition hover:text-indigo-600 dark:hover:text-indigo-400"><x-icon name="arrow-left" class="size-4" /> Личный кабинет</a>
        </div>
    </aside>

    <section class="flex min-h-0 min-w-0 flex-1 flex-col bg-white dark:bg-zinc-900">
        <header class="flex min-h-20 shrink-0 items-center justify-between gap-3 border-b border-zinc-100 dark:border-zinc-800 px-4 py-3 sm:px-8">
            <div class="flex min-w-0 items-center gap-3">
                <x-button x-on:click="historyOpen = ! historyOpen" icon="bars-3" aria-label="Открыть историю чатов" x-bind:aria-expanded="historyOpen" flat color="zinc" class="dark:text-zinc-300! dark:[&_svg]:text-zinc-300! dark:hover:bg-zinc-800! size-11 shrink-0 p-2.5! lg:hidden [&_svg]:size-6!" />
                <div class="min-w-0">
                    <h1 class="truncate text-sm font-semibold text-slate-900 dark:text-zinc-100">{{ $this->selectedChat?->title ?? 'Чаты' }}</h1>
                    @if ($this->selectedChat !== null)
                        <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-500 dark:text-zinc-400">
                            <x-button wire:click="openSettings" flat color="zinc" aria-label="Выбрать модель" :title="$this->selectedChat->chatModel->displayName()" class="max-w-full justify-start! gap-1! p-0! text-xs! font-normal! text-slate-500! dark:text-zinc-400!">
                                <span class="truncate">{{ $this->selectedChat->chatModel->displayName() }}</span>
                                <x-icon name="chevron-down" class="size-3 shrink-0" />
                            </x-button>
                            <span class="whitespace-nowrap">· Контекст: {{ $this->selectedChat->context_depth === 0 ? 'выкл.' : $this->selectedChat->context_depth }}</span>
                        </div>
                    @else
                        <p class="mt-1 truncate text-xs text-slate-500 dark:text-zinc-400">Все ваши нейросети в одном месте</p>
                    @endif
                </div>
            </div>
            @if ($this->selectedChat !== null)
                <div class="flex shrink-0 items-center gap-1">
                    <x-dropdown>
                        <x-slot:action><x-button x-on:click="show = !show" icon="ellipsis-horizontal" aria-label="Действия с чатом" flat color="zinc" class="dark:text-zinc-300! dark:[&_svg]:text-zinc-300! dark:hover:bg-zinc-800! size-11 p-2.5! [&_svg]:size-6!" /></x-slot:action>
                        <x-dropdown.items wire:click="openRenaming" text="Переименовать" icon="pencil" />
                        <x-dropdown.items wire:click="deleteChat" wire:confirm="Удалить чат? Он исчезнет из списка, но останется в системе." text="Удалить" icon="trash" separator />
                    </x-dropdown>
                </div>
            @endif
        </header>

        @if ($this->selectedChat === null)
            <div class="flex min-h-0 flex-1 flex-col items-center justify-start overflow-y-auto px-6 py-8 text-center lg:justify-center lg:py-10">
                <div class="mb-6 flex size-16 shrink-0 items-center justify-center rounded-2xl bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-400"><x-icon name="sparkles" class="size-8" /></div>
                <p class="mb-3 text-xs font-semibold tracking-widest text-indigo-500 uppercase">Пространство для ваших идей</p>
                <h2 class="text-3xl font-semibold tracking-tight text-slate-950 dark:text-zinc-100 sm:text-4xl">С чего начнём?</h2>
                <p class="mt-4 max-w-md text-sm leading-7 text-slate-500 dark:text-zinc-400">Разобраться в сложном, придумать новое или найти нужные слова. Выберите модель и начните разговор.</p>
                <div class="mt-7"><x-button wire:click="openCreation" text="Создать чат" icon="plus" round="xl" /></div>
                <x-recent-chats :chats="$this->chats" />
                <div class="mt-12 grid w-full max-w-2xl shrink-0 gap-3 text-left sm:grid-cols-3">
                    <div class="rounded-2xl border border-zinc-200 dark:border-zinc-700 p-5"><x-icon name="pencil-square" class="mb-3 size-5 text-indigo-500" /><p class="text-sm font-medium">Тексты и идеи</p><p class="mt-2 text-xs leading-5 text-slate-500 dark:text-zinc-400">От первого наброска до готового текста</p></div>
                    <div class="rounded-2xl border border-zinc-200 dark:border-zinc-700 p-5"><x-icon name="code-bracket" class="mb-3 size-5 text-indigo-500" /><p class="text-sm font-medium">Код и задачи</p><p class="mt-2 text-xs leading-5 text-slate-500 dark:text-zinc-400">Разобрать ошибку и найти решение</p></div>
                    <div class="rounded-2xl border border-zinc-200 dark:border-zinc-700 p-5"><x-icon name="academic-cap" class="mb-3 size-5 text-indigo-500" /><p class="text-sm font-medium">Новые знания</p><p class="mt-2 text-xs leading-5 text-slate-500 dark:text-zinc-400">Понятные объяснения сложных вещей</p></div>
                </div>
            </div>
        @else
            <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain" x-data="{ follow: true, observer: null, init() { this.$nextTick(() => { this.$el.scrollTop = this.$el.scrollHeight; }); this.observer = new MutationObserver(() => { if (this.follow) this.$el.scrollTop = this.$el.scrollHeight; }); this.observer.observe(this.$el, { childList: true, subtree: true, characterData: true }); }, destroy() { this.observer?.disconnect(); } }" x-on:scroll.passive="follow = $el.scrollHeight - $el.scrollTop - $el.clientHeight < 100">
                <div class="mx-auto max-w-3xl space-y-8 px-4 py-8 sm:px-8">
                    @if ($this->messages->isEmpty() && ! $isGenerating)
                        <div class="py-16 text-center">
                            <x-icon name="chat-bubble-left-right" class="mx-auto mb-5 size-10 text-indigo-300" />
                            <h2 class="text-xl font-semibold text-slate-900 dark:text-zinc-100">Начните разговор</h2>
                            <p class="mt-3 text-sm leading-6 text-slate-500 dark:text-zinc-400">Задайте вопрос или опишите задачу.<br>{{ $this->selectedChat->chatModel->displayName() }} поможет с решением.</p>
                        </div>
                    @endif
                    @foreach ($this->messages as $message)
                        <article wire:key="message-{{ $message->id }}" @class(['min-w-0', 'ml-auto max-w-[88%]' => ! $message->isAssistant()])>
                            <p @class(['mb-2 flex items-center gap-2 text-xs font-medium text-slate-500 dark:text-zinc-400', 'justify-end' => ! $message->isAssistant()])>
                                @if ($message->isAssistant()) <span class="flex size-6 items-center justify-center rounded-lg bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-400"><x-icon name="sparkles" class="size-3.5" /></span> @endif
                                {{ $message->isAssistant() ? ($message->chatModel?->displayName() ?? 'Модель') : 'Вы' }}
                            </p>
                            @if ($message->isAssistant())
                                <div class="text-[15px] leading-7 wrap-anywhere text-slate-800 dark:text-zinc-200 [&_p]:my-4 [&_p:first-child]:mt-0 [&_h1]:mt-7 [&_h1]:text-xl [&_h1]:font-semibold [&_h2]:mt-7 [&_h2]:text-lg [&_h2]:font-semibold [&_h3]:mt-6 [&_h3]:font-semibold [&_ul]:my-4 [&_ul]:list-disc [&_ul]:pl-6 [&_ol]:my-4 [&_ol]:list-decimal [&_ol]:pl-6 [&_li]:my-1 [&_blockquote]:my-4 [&_blockquote]:border-l-2 [&_blockquote]:border-indigo-200 dark:[&_blockquote]:border-indigo-700 [&_blockquote]:pl-4 [&_blockquote]:text-slate-500 dark:[&_blockquote]:text-zinc-400 [&_pre]:my-4 [&_pre]:overflow-x-auto [&_pre]:rounded-xl [&_pre]:bg-slate-950 [&_pre]:p-4 [&_pre]:text-slate-100 [&_code]:font-mono [&_code]:text-[13px] [&_a]:text-indigo-600 dark:[&_a]:text-indigo-400 [&_a]:underline [&_table]:my-4 [&_table]:block [&_table]:overflow-x-auto [&_th]:border [&_th]:border-zinc-200 dark:[&_th]:border-zinc-700 [&_th]:bg-slate-50 dark:[&_th]:bg-zinc-950 [&_th]:px-3 [&_td]:border [&_td]:border-zinc-200 dark:[&_td]:border-zinc-700 [&_td]:px-3 [&_hr]:my-6 [&_hr]:border-zinc-200 dark:[&_hr]:border-zinc-700">
                                    {!! \Illuminate\Support\Str::markdown($message->content, ['html_input' => 'escape', 'allow_unsafe_links' => false]) !!}
                                </div>
                            @else
                                <div class="rounded-2xl rounded-tr-sm bg-indigo-50 dark:bg-indigo-500/15 px-5 py-3 text-[15px] leading-7 whitespace-pre-wrap wrap-anywhere text-slate-800 dark:text-zinc-200">{{ $message->content }}</div>
                            @endif
                            @if ($message->isAssistant())
                                <div class="mt-3 flex flex-wrap items-center gap-2 text-sm text-slate-500 dark:text-zinc-400">
                                    @if ($message->status !== \App\Enums\ChatMessageStatus::Completed)
                                        <x-badge :text="$message->status->label()" color="amber" light round sm />
                                    @endif
                                    @if ($message->charged_amount !== null)
                                        <span>Списано: {{ \App\Support\Money::format($message->charged_amount) }}</span>
                                    @endif
                                </div>
                            @endif
                        </article>
                    @endforeach
                    @if ($isGenerating)
                        <article wire:key="pending-question" class="ml-auto max-w-[88%]">
                            <p class="mb-2 text-right text-xs font-medium text-slate-500 dark:text-zinc-400">Вы</p>
                            <div class="rounded-2xl rounded-tr-sm bg-indigo-50 dark:bg-indigo-500/15 px-5 py-3 text-[15px] leading-7 whitespace-pre-wrap wrap-anywhere text-slate-800 dark:text-zinc-200">{{ $pendingQuestion }}</div>
                        </article>
                        <article wire:key="pending-answer" class="min-w-0">
                            <p class="mb-2 flex items-center gap-2 text-xs font-medium text-slate-500 dark:text-zinc-400"><x-icon name="sparkles" class="size-5 text-indigo-500" />{{ $this->selectedChat->chatModel->displayName() }}</p>
                            <div class="text-[15px] leading-7 whitespace-pre-wrap wrap-anywhere text-slate-800 dark:text-zinc-200" wire:stream="answer"></div>
                            <p class="mt-3 flex items-center gap-2 text-xs text-slate-400" role="status"><span class="size-1.5 rounded-full bg-indigo-500 motion-safe:animate-pulse"></span>Модель отвечает…</p>
                        </article>
                    @endif
                </div>
            </div>
            <div class="shrink-0 bg-white dark:bg-zinc-900 px-4 pt-3 pb-4 sm:px-8 sm:pb-5">
                <div class="mx-auto max-w-3xl">
                    @if ($this->canSendMessages)
                        <form wire:submit="sendMessage" class="flex items-center gap-1 rounded-2xl border border-zinc-200 bg-white p-1.5 shadow-sm focus-within:border-indigo-400 dark:border-zinc-700 dark:bg-zinc-900 [&_div:has(>textarea)]:ring-0!">
                            <div class="min-w-0 flex-1">
                                <x-textarea id="chat-draft" wire:model="draft" aria-label="Сообщение" rows="1" maxlength="20000" placeholder="Напишите сообщение…" :disabled="$isGenerating" class="h-11! min-h-0! border-0! px-2! py-2! text-base! leading-7! shadow-none! ring-0!" x-on:keydown.enter="if (!$event.shiftKey && !$event.isComposing && window.matchMedia('(pointer: fine)').matches) { $event.preventDefault(); if ($el.value.trim()) $el.form.requestSubmit(); }" />
                            </div>
                            <x-button type="button" x-on:click="$wire.showComposer = true" icon="arrows-pointing-out" aria-label="Развернуть поле сообщения" title="Развернуть поле сообщения" flat color="zinc" class="size-11 shrink-0 p-2.5! dark:text-zinc-300! dark:[&_svg]:text-zinc-300!" :disabled="$isGenerating" />
                            @if ($isGenerating)
                                <x-button type="button" wire:click="stopGeneration" icon="stop" aria-label="Остановить" title="Остановить" color="zinc" round="xl" class="size-11 shrink-0 p-2.5!" />
                            @else
                                <x-button type="submit" icon="arrow-up" aria-label="Отправить" title="Отправить" round="xl" class="size-11 shrink-0 p-2.5!" wire:loading.attr="disabled" wire:target="sendMessage" />
                            @endif
                        </form>
                    @else
                        <x-alert title="Модель недоступна" text="Переписка доступна для чтения. Выберите другую модель в настройках чата, чтобы продолжить." icon="exclamation-triangle" color="amber" light />
                    @endif
                </div>
            </div>
        @endif
    </section>

    <x-modal id="message-composer" wire="showComposer" title="Сообщение" size="full">
        <form wire:submit="sendMessage" x-data x-trap.noscroll="$wire.showComposer" class="flex min-h-[calc(100dvh-5.25rem)] flex-col gap-4">
            <div class="flex-1">
                <x-textarea id="expanded-chat-draft" wire:model="draft" aria-label="Сообщение на весь экран" maxlength="20000" placeholder="Напишите сообщение…" class="h-[calc(100dvh-13rem)]! min-h-40 text-base!" />
            </div>
            <div class="flex justify-end gap-2 pb-[env(safe-area-inset-bottom)]">
                <x-button type="button" x-on:click="$wire.showComposer = false" text="Свернуть" icon="arrows-pointing-in" flat color="zinc" class="dark:text-zinc-300! dark:[&_svg]:text-zinc-300!" />
                <x-button type="submit" text="Отправить" icon="arrow-up" wire:loading.attr="disabled" wire:target="sendMessage" />
            </div>
        </form>
    </x-modal>

    <x-modal wire="showCreation" title="Новый чат" center="md" size="2xl" scrollable>
        @if ($models === [])
            <p class="text-sm text-slate-500 dark:text-zinc-400">
                Доступных моделей нет. Загляните позже — каталог обновляется ежедневно.
            </p>
        @else
            <div class="space-y-3" x-data="{ modelSearch: '' }">
                <p class="text-sm leading-6 text-slate-500 dark:text-zinc-400">Выберите помощника для своей задачи. Модель можно сменить в настройках в любой момент.</p>
                <x-input x-model="modelSearch" placeholder="Найти модель" aria-label="Найти модель" icon="magnifying-glass" />
                @foreach ($models as $model)
                    <label
                        wire:key="model-{{ $model->id }}"
                        x-show="$el.textContent.toLowerCase().includes(modelSearch.toLowerCase())"
                        @class([
                            'flex cursor-pointer gap-3 rounded-2xl border px-4 py-3 transition',
                            'border-indigo-300 dark:border-indigo-500 bg-indigo-50/70 dark:bg-indigo-500/15' => $newChatModelId === $model->id,
                            'border-zinc-200 dark:border-zinc-700 hover:border-indigo-200 dark:hover:border-indigo-700' => $newChatModelId !== $model->id,
                        ])
                    >
                        <x-radio wire:model.live="newChatModelId" value="{{ $model->id }}" :aria-label="$model->name" class="mt-1" />

                        <span class="min-w-0">
                            <span class="block text-sm font-semibold text-slate-900 dark:text-zinc-100">{{ $model->name }}</span>
                            @if ($model->description !== null)
                                <span class="mt-1 block text-xs leading-relaxed text-slate-500 dark:text-zinc-400">{{ $model->description }}</span>
                            @endif
                            <span class="mt-2 block text-xs text-slate-600 dark:text-zinc-400">
                                Входящие: {{ \App\Support\Money::format($model->inputPricePer1000Tokens) }} за 1000 токенов ·
                                исходящие: {{ \App\Support\Money::format($model->outputPricePer1000Tokens) }} за 1000 токенов
                            </span>
                        </span>
                    </label>
                @endforeach
            </div>

            <x-error property="newChatModelId" class="mt-3" />
        @endif

        <x-slot:footer>
            <div class="flex justify-end gap-2">
                <x-button class="dark:text-zinc-300! dark:[&_svg]:text-zinc-300! dark:hover:bg-zinc-800!" wire:click="$set('showCreation', false)" text="Отмена" flat color="zinc" />
                <x-button wire:click="createChat" loading="createChat" text="Создать" icon="plus" :disabled="$models === []" />
            </div>
        </x-slot:footer>
    </x-modal>

    <x-modal wire="showRenaming" title="Переименовать чат" center="md">
        <x-input wire:model="title" label="Название" maxlength="60" />
        <p class="mt-2 text-xs text-slate-500 dark:text-zinc-400">
            После переименования название перестанет обновляться автоматически.
        </p>

        <x-slot:footer>
            <div class="flex justify-end gap-2">
                <x-button class="dark:text-zinc-300! dark:[&_svg]:text-zinc-300! dark:hover:bg-zinc-800!" wire:click="$set('showRenaming', false)" text="Отмена" flat color="zinc" />
                <x-button wire:click="renameChat" loading="renameChat" text="Сохранить" />
            </div>
        </x-slot:footer>
    </x-modal>

    <x-modal wire="showSettings" title="Настройки чата" center="md">
        <div class="space-y-6 [&_label]:mb-2 [&_button[aria-haspopup=listbox]]:min-h-12 [&_button[aria-haspopup=listbox]]:rounded-xl [&_button[aria-haspopup=listbox]]:px-2 [&_button[aria-haspopup=listbox]]:py-3 [&_button[aria-haspopup=listbox]]:text-base [&_li]:px-4 [&_li]:py-3">
            <x-select.styled
                wire:model="settingsChatModelId"
                label="Модель"
                searchable
                required
                :options="collect($models)->map(fn ($model) => ['label' => $model->name, 'value' => $model->id])->all()"
                select="label:label|value:value"
            />

            <div>
                <x-select.styled
                    wire:model="settingsContextDepth"
                    label="Глубина контекста"
                    required
                    :options="collect(range(\App\Models\Chat::MIN_CONTEXT_DEPTH, \App\Models\Chat::MAX_CONTEXT_DEPTH))
                        ->map(fn (int $depth): array => [
                            'label' => $depth === 0 ? 'Контекст отключён' : $depth.' сообщ.',
                            'value' => $depth,
                        ])->all()"
                    select="label:label|value:value"
                />
                <p class="mt-3 text-sm leading-6 text-slate-500 dark:text-zinc-400">
                    Сколько последних сообщений уходит в запрос вместе с новым. Ноль — контекст отключён,
                    каждое сообщение уходит само по себе. Чем больше контекст, тем больше входящих токенов
                    и выше стоимость сообщения.
                </p>
            </div>
        </div>

        <x-slot:footer>
            <div class="flex justify-end gap-2">
                <x-button class="dark:text-zinc-300! dark:[&_svg]:text-zinc-300! dark:hover:bg-zinc-800!" wire:click="$set('showSettings', false)" text="Отмена" flat color="zinc" />
                <x-button wire:click="saveSettings" loading="saveSettings" text="Сохранить" />
            </div>
        </x-slot:footer>
    </x-modal>
</div>
