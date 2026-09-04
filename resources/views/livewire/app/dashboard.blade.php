<div>
    <h1 class="text-2xl font-semibold text-zinc-900">
        Здравствуйте, {{ auth()->user()?->name }}
    </h1>

    <p class="mt-4 text-zinc-700">
        Кабинет готов к работе. Разделы генерации появятся здесь по мере готовности.
    </p>

    <div class="mt-8 grid gap-4 sm:grid-cols-3">
        @foreach ([
            ['Чаты', 'Переписка с языковыми моделями и настройка глубины контекста.'],
            ['Изображения', 'Создание нового изображения и изменение существующего по промпту.'],
            ['Видео', 'Генерация видео по той же механике, что и изображения.'],
        ] as [$section, $description])
            <div class="rounded-xl border border-zinc-200 bg-white p-5">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="font-medium text-zinc-900">{{ $section }}</h2>
                    <span class="rounded-full bg-zinc-100 px-2 py-0.5 text-xs text-zinc-600">скоро</span>
                </div>
                <p class="mt-2 text-sm text-zinc-600">{{ $description }}</p>
            </div>
        @endforeach
    </div>
</div>
