<div class="space-y-5 sm:space-y-10">
    <section class="max-w-3xl space-y-2 sm:space-y-4">
        <x-badge text="Личное пространство" color="indigo" light round />
        <h1 class="text-2xl leading-tight font-semibold tracking-tight text-slate-950 dark:text-zinc-100 sm:text-4xl">
            Здравствуйте, {{ auth()->user()?->name }}
        </h1>
        <p class="text-sm sm:text-lg leading-relaxed text-slate-500 dark:text-zinc-400">
            Чаты, изображения, видео и аудио уже доступны.
        </p>
    </section>

    <section aria-label="Разделы генерации" class="grid grid-cols-2 gap-3 sm:gap-5">
        @foreach ([
            ['chat-bubble-left-right', 'Чаты', 'Место, где рождаются идеи.', 'Переписка с языковыми моделями и настройка глубины контекста.', 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-400', route('chats.index')],
            ['photo', 'Изображения', 'От слов — к визуальному образу.', 'Создание нового изображения и изменение существующего по промпту.', 'bg-fuchsia-50 text-fuchsia-600 dark:bg-fuchsia-500/15 dark:text-fuchsia-400', route('images.index')],
            ['film', 'Видео', 'Ваши идеи в движении.', 'Создание ролика по тексту, оживление изображения и изменение видео.', 'bg-teal-50 text-teal-600 dark:bg-teal-500/15 dark:text-teal-400', route('videos.index')],
            ['musical-note', 'Аудио', 'Придайте идеям звучание.', 'Озвучка текста выбранным голосом, музыка, звуковые эффекты, расшифровка записи в текст, изменение готовой записи и звук к своему ролику.', 'bg-amber-50 text-amber-600 dark:bg-amber-500/15 dark:text-amber-400', route('audio.index')],
        ] as [$icon, $section, $tagline, $description, $accent, $link])
            <div wire:key="section-{{ $icon }}" class="relative flex min-w-0">
                <a href="{{ $link }}" wire:navigate aria-label="Перейти к разделу «{{ $section }}»" class="group block min-w-0 flex-1 rounded-2xl focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-500">
                    <x-card class="h-full" round="2xl" bordered shadowless paddingless>
                        <div class="flex h-full min-w-0 flex-col gap-3 p-3 sm:gap-6 sm:p-7">
                            <div class="flex items-center justify-between gap-2">
                                <div class="rounded-xl p-2 sm:rounded-2xl sm:p-3 {{ $accent }}"><x-icon :name="$icon" class="size-5 sm:size-7" /></div>
                                <span class="hidden sm:inline-flex"><x-badge text="Открыт" color="indigo" light round /></span>
                            </div>
                            <div class="space-y-2 sm:space-y-3">
                                <h2 class="text-sm font-semibold text-slate-900 sm:text-xl dark:text-zinc-100">{{ $section }}</h2>
                                <p class="text-xs font-medium text-slate-700 sm:text-sm dark:text-zinc-300">{{ $tagline }}</p>
                                <p class="hidden text-sm leading-relaxed text-slate-500 sm:block dark:text-zinc-400">{{ $description }}</p>
                            </div>
                            <div class="mt-auto flex flex-wrap items-center gap-2">
                                <span class="inline-flex min-h-10 items-center gap-2 rounded-xl bg-indigo-600 px-3 py-2 text-sm font-medium text-white group-hover:brightness-110">
                                    Открыть <x-icon name="arrow-right" class="size-4" />
                                </span>
                                @if ($icon === 'photo')
                                    <span aria-hidden="true" class="invisible inline-flex min-h-10 items-center gap-1.5 rounded-xl border px-3 py-2 text-xs font-semibold sm:text-sm">
                                        <x-icon name="sparkles" class="size-4" /> Редактор
                                    </span>
                                @endif
                            </div>
                        </div>
                    </x-card>
                </a>
                @if ($icon === 'photo')
                    <x-image-editor-link class="absolute right-3 bottom-3 z-10 sm:right-7 sm:bottom-7" />
                @endif
            </div>
        @endforeach
    </section>

</div>
