<div class="space-y-10">
    <section class="max-w-3xl space-y-4">
        <x-badge text="Личное пространство" color="indigo" light round />
        <h1 class="text-3xl leading-tight font-semibold tracking-tight text-slate-950 dark:text-zinc-100 sm:text-4xl">
            Здравствуйте, {{ auth()->user()?->name }}
        </h1>
        <p class="text-lg leading-relaxed text-slate-500 dark:text-zinc-400">
            Чаты, изображения и видео уже доступны. Аудио и музыка — скоро.
        </p>
    </section>

    <section aria-label="Разделы генерации" class="grid gap-5 md:grid-cols-2">
        @foreach ([
            ['chat-bubble-left-right', 'Чаты', 'Место, где рождаются идеи.', 'Переписка с языковыми моделями и настройка глубины контекста.', 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-400', route('chats.index')],
            ['photo', 'Изображения', 'От слов — к визуальному образу.', 'Создание нового изображения и изменение существующего по промпту.', 'bg-fuchsia-50 text-fuchsia-600 dark:bg-fuchsia-500/15 dark:text-fuchsia-400', route('images.index')],
            ['film', 'Видео', 'Ваши идеи в движении.', 'Создание ролика по тексту, оживление изображения и изменение видео.', 'bg-teal-50 text-teal-600 dark:bg-teal-500/15 dark:text-teal-400', route('videos.index')],
            ['musical-note', 'Аудио / Музыка', 'Придайте идеям звучание.', 'Создание аудио и музыки с помощью нейросетей.', 'bg-amber-50 text-amber-600 dark:bg-amber-500/15 dark:text-amber-400', null],
        ] as [$icon, $section, $tagline, $description, $accent, $link])
            <div wire:key="section-{{ $icon }}" class="flex">
                <x-card round="2xl" bordered shadowless paddingless>
                    <div class="flex h-full flex-col gap-6 p-6 sm:p-7">
                        <div class="flex items-center justify-between gap-2">
                            <div class="rounded-2xl p-3 {{ $accent }}"><x-icon :name="$icon" class="size-7" /></div>
                            @if ($link === null)
                                <x-badge text="Скоро" color="zinc" light round />
                            @else
                                <x-badge text="Открыт" color="indigo" light round />
                            @endif
                        </div>
                        <div class="space-y-3">
                            <h2 class="text-xl font-semibold text-slate-900 dark:text-zinc-100">{{ $section }}</h2>
                            <p class="text-sm font-medium text-slate-700 dark:text-zinc-300">{{ $tagline }}</p>
                            <p class="text-sm leading-relaxed text-slate-500 dark:text-zinc-400">{{ $description }}</p>
                        </div>
                        @if ($link !== null)
                            <div class="mt-auto">
                                <x-button :href="$link" wire:navigate :text="'Перейти к разделу «'.$section.'»'" icon="arrow-right" position="right" round="xl" sm />
                            </div>
                        @endif
                    </div>
                </x-card>
            </div>
        @endforeach
    </section>

    <div class="dark:[&>div]:bg-indigo-500/15 dark:[&_*]:text-indigo-300">
    <x-alert title="Всё начинается с идеи" text="Ваш аккаунт уже создан. Здесь появятся инструменты для работы с текстом, изображениями и видео." icon="sparkles" color="indigo" light />
    </div>
</div>
