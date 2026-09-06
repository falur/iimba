<div class="space-y-12 sm:space-y-16">
    <section class="grid items-center gap-10 py-6 lg:grid-cols-[1.2fr_1fr] lg:gap-16 lg:py-12">
        <div class="space-y-7">
            <x-badge text="Ваше пространство для идей" color="indigo" light round />
            <h1 class="max-w-2xl text-4xl leading-tight font-semibold tracking-tight text-slate-950 dark:text-zinc-100 sm:text-6xl">
                Нейросети<br>в одном <span class="text-indigo-600 dark:text-indigo-400">месте.</span>
            </h1>
            <p class="max-w-xl text-lg leading-relaxed text-slate-600 dark:text-zinc-400">
                От первого вопроса до новой идеи. Чаты, изображения и видео — в одном пространстве с оплатой в рублях.
            </p>
            <div class="flex flex-wrap items-center gap-4">
                <x-button :href="route('login')" text="Войти" icon="arrow-right" position="right" lg round="xl" />
                <span class="text-sm text-slate-500 dark:text-zinc-400">Без пароля. По коду на почту.</span>
            </div>
        </div>
        <x-card round="2xl" bordered shadowless paddingless>
            <div class="space-y-6 bg-linear-to-br from-white to-indigo-50 dark:from-zinc-800 dark:to-zinc-900 p-6 sm:p-8">
                <div class="flex items-center justify-between gap-3">
                    <span class="text-xs font-semibold tracking-widest text-indigo-600 dark:text-indigo-400 uppercase">Больше возможностей</span>
                    <x-icon name="sparkles" class="size-6 text-indigo-500" />
                </div>
                <h2 class="text-2xl font-semibold tracking-tight text-slate-900 dark:text-zinc-100">Что создадим дальше?</h2>
                <div class="space-y-4">
                    @foreach ([['chat-bubble-left-right', 'Найти нужные слова', 'Обсуждайте идеи с языковыми моделями.'], ['photo', 'Представить невозможное', 'Превращайте описание в изображение.'], ['film', 'Добавить движение', 'Создавайте видео по своей задумке.']] as [$icon, $heading, $description])
                        <div wire:key="idea-{{ $icon }}" class="flex items-start gap-4">
                            <div class="rounded-xl bg-white dark:bg-zinc-900 p-3 text-indigo-600 dark:text-indigo-400 ring-1 ring-indigo-100"><x-icon :name="$icon" class="size-5" /></div>
                            <div class="space-y-1 pt-1">
                                <h3 class="font-medium text-slate-900 dark:text-zinc-100">{{ $heading }}</h3>
                                <p class="text-sm leading-relaxed text-slate-500 dark:text-zinc-400">{{ $description }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
                <x-badge text="Разделы генерации — скоро" color="zinc" light round />
            </div>
        </x-card>
    </section>
    <section class="grid gap-6 border-t border-indigo-100 pt-8 sm:grid-cols-3">
        @foreach ([['01', 'Один аккаунт', 'Вход по одноразовому коду на почту. Никаких новых паролей.'], ['02', 'Оплата в рублях', 'Один внутренний баланс для всех нейросетей — после запуска генераций.'], ['03', 'Понятная стоимость', 'Стоимость запроса будет видна до его отправки.']] as [$number, $heading, $description])
            <div wire:key="benefit-{{ $number }}" class="space-y-3">
                <span class="text-xs font-semibold text-indigo-500">{{ $number }}</span>
                <h2 class="text-lg font-semibold text-slate-900 dark:text-zinc-100">{{ $heading }}</h2>
                <p class="max-w-sm text-sm leading-relaxed text-slate-500 dark:text-zinc-400">{{ $description }}</p>
            </div>
        @endforeach
    </section>
</div>
