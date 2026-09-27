<div x-data="iimbaLandingEffects()" class="space-y-12 sm:space-y-16">
    <section class="grid items-start gap-10 py-6 lg:grid-cols-[1.1fr_1fr] lg:gap-16 lg:py-10">
        <div data-reveal class="space-y-7">
            <x-badge text="Искусственный интеллект для ваших идей" color="indigo" light round />
            <h1 class="max-w-2xl text-4xl leading-tight font-semibold tracking-tight text-slate-950 dark:text-zinc-100 sm:text-6xl">
                Творческая студия<br><span class="bg-linear-to-r from-indigo-600 via-violet-600 to-fuchsia-600 bg-clip-text text-transparent dark:from-cyan-300 dark:via-indigo-300 dark:to-fuchsia-400">с силой ИИ</span>
            </h1>
            <p class="max-w-xl text-lg leading-relaxed text-slate-600 dark:text-zinc-400">
                Используйте возможности искусственного интеллекта в одном месте: общайтесь с нейросетями, создавайте картинки, видео и звук. По отдельности или шаг за шагом — от первого промпта до готового ролика.
            </p>
            <div class="flex flex-wrap gap-2" aria-label="Возможности сервиса">
                <x-badge text="Чаты" icon="chat-bubble-left-right" color="indigo" light round />
                <x-badge text="Изображения" icon="photo" color="violet" light round />
                <x-badge text="Видео" icon="film" color="rose" light round />
                <x-badge text="Аудио" icon="musical-note" color="amber" light round />
            </div>
            <div class="flex flex-wrap items-center gap-4">
                <x-button :href="route(auth()->check() ? 'app' : 'login')" wire:navigate :text="auth()->check() ? 'Личный кабинет' : 'Войти'" icon="arrow-right" position="right" lg round="xl" />
                <span class="text-sm text-slate-500 dark:text-zinc-400">Быстрый старт! <strong class="font-extrabold text-indigo-700 dark:text-indigo-200">Оплата в рублях.</strong></span>
            </div>
            <x-landing-photo-collage />
            <x-landing-media-tools />
        </div>
        <x-landing-workspace />
    </section>

    <section aria-labelledby="generation-modes" class="space-y-7">
        <div data-reveal class="max-w-2xl space-y-3">
            <p class="text-xs font-semibold tracking-widest text-indigo-600 uppercase dark:text-indigo-400">Начните с того, что у вас есть</p>
            <h2 id="generation-modes" class="text-3xl font-semibold tracking-tight text-slate-950 dark:text-zinc-100 sm:text-4xl">Слова, картинка или уже целое видео.</h2>
            <p class="leading-relaxed text-slate-500 dark:text-zinc-400">Создавайте с нуля, меняйте готовое и пробуйте новые варианты. Для каждой задачи — свой способ генерации.</p>
        </div>
        <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            <article data-reveal="0" data-landing-tilt class="flex flex-col gap-5 rounded-2xl border border-indigo-100 bg-white/80 p-6 transition-shadow duration-300 hover:shadow-xl hover:shadow-indigo-500/15 motion-reduce:transition-none dark:border-zinc-700 dark:bg-zinc-900/60">
                <div class="flex items-center gap-3">
                    <div class="rounded-xl bg-indigo-50 p-3 text-indigo-600 dark:bg-indigo-500/15 dark:text-indigo-400"><x-icon name="chat-bubble-left-right" class="size-6" /></div>
                    <h3 class="text-xl font-semibold text-slate-900 dark:text-zinc-100">Чаты</h3>
                </div>
                <p class="text-sm leading-relaxed text-slate-500 dark:text-zinc-400">Найдите ответ, напишите текст или подготовьте промпт для следующей генерации.</p>
                <ul class="space-y-3 border-t border-indigo-100 pt-4 text-sm text-slate-700 dark:border-zinc-700 dark:text-zinc-300">
                    <li class="flex items-center gap-2"><x-icon name="check" class="size-4 shrink-0 text-indigo-500" />Идеи и ответы на вопросы</li>
                    <li class="flex items-center gap-2"><x-icon name="check" class="size-4 shrink-0 text-indigo-500" />Тексты и сценарии</li>
                    <li class="flex items-center gap-2"><x-icon name="check" class="size-4 shrink-0 text-indigo-500" />Промпты для картинок и видео</li>
                </ul>
            </article>
            <article data-reveal="100" data-landing-tilt class="flex flex-col gap-5 rounded-2xl border border-violet-100 bg-white/80 p-6 transition-shadow duration-300 hover:shadow-xl hover:shadow-violet-500/15 motion-reduce:transition-none dark:border-zinc-700 dark:bg-zinc-900/60">
                <div class="flex items-center gap-3">
                    <div class="rounded-xl bg-violet-50 p-3 text-violet-600 dark:bg-violet-500/15 dark:text-violet-400"><x-icon name="photo" class="size-6" /></div>
                    <h3 class="text-xl font-semibold text-slate-900 dark:text-zinc-100">Изображения</h3>
                </div>
                <p class="text-sm leading-relaxed text-slate-500 dark:text-zinc-400">Опишите то, что хотите увидеть, или загрузите картинку и задайте изменения.</p>
                <ul class="space-y-4 border-t border-violet-100 pt-4 dark:border-zinc-700">
                    <li class="space-y-1"><h4 class="text-sm font-medium text-violet-700 dark:text-violet-300">Текст → Картинка</h4><p class="text-sm text-slate-500 dark:text-zinc-400">Новое изображение по описанию.</p></li>
                    <li class="space-y-1"><h4 class="text-sm font-medium text-violet-700 dark:text-violet-300">Картинка → Картинка</h4><p class="text-sm text-slate-500 dark:text-zinc-400">Изменения на основе исходного кадра.</p></li>
                </ul>
            </article>
            <article data-reveal="200" data-landing-tilt class="flex flex-col gap-5 rounded-2xl border border-rose-100 bg-white/80 p-6 transition-shadow duration-300 hover:shadow-xl hover:shadow-rose-500/15 motion-reduce:transition-none dark:border-zinc-700 dark:bg-zinc-900/60">
                <div class="flex items-center gap-3">
                    <div class="rounded-xl bg-rose-50 p-3 text-rose-600 dark:bg-rose-500/15 dark:text-rose-400"><x-icon name="film" class="size-6" /></div>
                    <h3 class="text-xl font-semibold text-slate-900 dark:text-zinc-100">Видео</h3>
                </div>
                <p class="text-sm leading-relaxed text-slate-500 dark:text-zinc-400">Превратите задумку в ролик, оживите изображение или измените готовое видео.</p>
                <ul class="space-y-4 border-t border-rose-100 pt-4 dark:border-zinc-700">
                    <li class="space-y-1"><h4 class="text-sm font-medium text-rose-700 dark:text-rose-300">Текст → Видео</h4><p class="text-sm text-slate-500 dark:text-zinc-400">Ролик по вашему описанию.</p></li>
                    <li class="space-y-1"><h4 class="text-sm font-medium text-rose-700 dark:text-rose-300">Картинка → Видео</h4><p class="text-sm text-slate-500 dark:text-zinc-400">Движение в статичном кадре.</p></li>
                    <li class="space-y-1"><h4 class="text-sm font-medium text-rose-700 dark:text-rose-300">Видео → Видео</h4><p class="text-sm text-slate-500 dark:text-zinc-400">Новая версия исходного ролика.</p></li>
                </ul>
            </article>
            <article data-reveal="300" data-landing-tilt class="flex flex-col gap-5 rounded-2xl border border-amber-100 bg-white/80 p-6 transition-shadow duration-300 hover:shadow-xl hover:shadow-amber-500/15 motion-reduce:transition-none dark:border-zinc-700 dark:bg-zinc-900/60">
                <div class="flex items-center gap-3">
                    <div class="rounded-xl bg-amber-50 p-3 text-amber-600 dark:bg-amber-500/15 dark:text-amber-400"><x-icon name="musical-note" class="size-6" /></div>
                    <h3 class="text-xl font-semibold text-slate-900 dark:text-zinc-100">Аудио</h3>
                </div>
                <p class="text-sm leading-relaxed text-slate-500 dark:text-zinc-400">Озвучьте текст выбранным голосом, сочините трек или создайте звуковой эффект.</p>
                <ul class="space-y-4 border-t border-amber-100 pt-4 dark:border-zinc-700">
                    <li class="space-y-1"><h4 class="text-sm font-medium text-amber-700 dark:text-amber-300">Озвучка</h4><p class="text-sm text-slate-500 dark:text-zinc-400">Текст, произнесённый выбранным голосом.</p></li>
                    <li class="space-y-1"><h4 class="text-sm font-medium text-amber-700 dark:text-amber-300">Музыка</h4><p class="text-sm text-slate-500 dark:text-zinc-400">Трек по описанию звучания.</p></li>
                    <li class="space-y-1"><h4 class="text-sm font-medium text-amber-700 dark:text-amber-300">Эффекты</h4><p class="text-sm text-slate-500 dark:text-zinc-400">Короткий звук по описанию.</p></li>
                </ul>
            </article>
        </div>
        <p class="text-sm text-slate-500 dark:text-zinc-400">Доступные режимы и параметры зависят от выбранной модели.</p>
    </section>

    <section data-reveal class="grid gap-6 border-t border-indigo-100 pt-8 dark:border-zinc-700 sm:grid-cols-3">
        @foreach ([['01', 'Один аккаунт', 'Вход по одноразовому коду на почту. Никаких новых паролей.'], ['02', 'Оплата в рублях', 'Один внутренний баланс для чатов, изображений и видео.'], ['03', 'Понятная стоимость', 'Тарифы чат-моделей и примерная цена генерации видны до запуска.']] as [$number, $heading, $description])
            <div wire:key="benefit-{{ $number }}" class="space-y-3">
                <span class="text-xs font-semibold text-indigo-500">{{ $number }}</span>
                <h2 class="text-lg font-semibold text-slate-900 dark:text-zinc-100">{{ $heading }}</h2>
                <p class="max-w-sm text-sm leading-relaxed text-slate-500 dark:text-zinc-400">{{ $description }}</p>
            </div>
        @endforeach
    </section>
</div>
