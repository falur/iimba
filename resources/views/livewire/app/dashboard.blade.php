<div class="space-y-10">
    <section class="max-w-3xl space-y-4">
        <x-badge text="Личное пространство" color="indigo" light round />
        <h1 class="text-3xl leading-tight font-semibold tracking-tight text-slate-950 sm:text-4xl">
            Здравствуйте, {{ auth()->user()?->name }}
        </h1>
        <p class="text-lg leading-relaxed text-slate-500">
            Кабинет готов к работе. Разделы генерации появятся здесь по мере готовности.
        </p>
    </section>

    <section aria-label="Разделы генерации" class="grid gap-5 md:grid-cols-3">
        @foreach ([
            ['chat-bubble-left-right', 'Чаты', 'Место, где рождаются идеи.', 'Переписка с языковыми моделями и настройка глубины контекста.', 'bg-indigo-50 text-indigo-600'],
            ['photo', 'Изображения', 'От слов — к визуальному образу.', 'Создание нового изображения и изменение существующего по промпту.', 'bg-fuchsia-50 text-fuchsia-600'],
            ['film', 'Видео', 'Ваши идеи в движении.', 'Генерация видео по той же механике, что и изображения.', 'bg-teal-50 text-teal-600'],
        ] as [$icon, $section, $tagline, $description, $accent])
            <div wire:key="section-{{ $icon }}" class="flex">
                <x-card round="2xl" bordered shadowless paddingless>
                    <div class="flex h-full flex-col gap-6 p-6 sm:p-7">
                        <div class="flex items-center justify-between gap-2">
                            <div class="rounded-2xl p-3 {{ $accent }}"><x-icon :name="$icon" class="size-7" /></div>
                            <x-badge text="Скоро" color="zinc" light round />
                        </div>
                        <div class="space-y-3">
                            <h2 class="text-xl font-semibold text-slate-900">{{ $section }}</h2>
                            <p class="text-sm font-medium text-slate-700">{{ $tagline }}</p>
                            <p class="text-sm leading-relaxed text-slate-500">{{ $description }}</p>
                        </div>
                    </div>
                </x-card>
            </div>
        @endforeach
    </section>
    <x-alert title="Всё начинается с идеи" text="Ваш аккаунт уже создан. Здесь появятся инструменты для работы с текстом, изображениями и видео." icon="sparkles" color="indigo" light />
</div>
