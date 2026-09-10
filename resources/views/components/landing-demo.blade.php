<div x-data="iimbaLandingDemo()" class="relative isolate overflow-hidden rounded-3xl border border-white/70 bg-white/65 shadow-2xl shadow-indigo-950/10 ring-1 ring-indigo-200/30 backdrop-blur-2xl dark:border-white/20 dark:bg-slate-950/45 dark:shadow-violet-950/30 dark:ring-white/5">
    <div aria-hidden="true" class="pointer-events-none absolute inset-x-8 top-0 h-px bg-linear-to-r from-transparent via-white/90 to-transparent"></div>
    <div class="flex items-center justify-between gap-3 px-5 pt-5 sm:px-6">
        <h2 class="text-xs font-semibold tracking-widest text-indigo-600 uppercase dark:text-indigo-400">Одна идея — три шага</h2>
        <span class="flex items-center gap-1.5 text-xs text-slate-600 dark:text-slate-300"><span class="size-1.5 rounded-full bg-emerald-500"></span>Демо</span>
    </div>
    <div x-cloak class="mx-3 my-4 grid grid-cols-3 gap-1 rounded-2xl border border-white/50 bg-white/40 p-1.5 dark:border-white/10 dark:bg-white/5 sm:mx-4" role="group" aria-label="Шаги демонстрации">
        <x-button color="zinc" flat sm round="xl" x-on:click="select(0)" x-bind:aria-pressed="step === 0" x-bind:class="step === 0 ? 'bg-linear-to-br! from-indigo-500! to-violet-600! text-white! shadow-lg! shadow-indigo-500/25! dark:text-white!' : 'text-slate-600! dark:text-zinc-300!'" class="min-h-10 motion-reduce:transition-none">
            <span class="opacity-60">01</span> Чат
        </x-button>
        <x-button color="zinc" flat sm round="xl" x-on:click="select(1)" x-bind:aria-pressed="step === 1" x-bind:class="step === 1 ? 'bg-linear-to-br! from-violet-500! to-fuchsia-600! text-white! shadow-lg! shadow-violet-500/25! dark:text-white!' : 'text-slate-600! dark:text-zinc-300!'" class="min-h-10 motion-reduce:transition-none">
            <span class="opacity-60">02</span> Картинка
        </x-button>
        <x-button color="zinc" flat sm round="xl" x-on:click="select(2, true)" x-bind:aria-pressed="step === 2" x-bind:class="step === 2 ? 'bg-linear-to-br! from-fuchsia-500! to-rose-600! text-white! shadow-lg! shadow-rose-500/25! dark:text-white!' : 'text-slate-600! dark:text-zinc-300!'" class="min-h-10 motion-reduce:transition-none">
            <span class="opacity-60">03</span> Видео
        </x-button>
    </div>
    <div class="relative isolate mx-3 h-108 overflow-hidden rounded-2xl bg-slate-900 ring-1 ring-black/5 dark:ring-white/10 sm:mx-4 sm:h-104">
        <img src="{{ asset('landing-assets/landing/mountain-cabin.webp') }}" alt="Домик с тёплым светом в окнах среди гор и хвойного леса на рассвете" width="1600" height="900" fetchpriority="high" class="absolute inset-0 size-full object-cover transition duration-700 motion-reduce:transition-none" x-bind:class="step === 0 ? 'brightness-50' : 'brightness-100'">
        <video x-ref="video" x-show="step === 2 && !videoFailed" x-cloak x-bind:src="step === 2 ? '{{ asset('videos/landing/mountain-cabin-alive.mp4') }}' : null" poster="{{ asset('landing-assets/landing/mountain-cabin.webp') }}" controls muted playsinline preload="none" x-on:play="if (step === 2) playing = true" x-on:pause="if (step === 2) playing = false" x-on:ended="if (step === 2) playing = false" x-on:error="failVideo()" aria-label="Видео: птицы летят над домиком в горах, облака и туман плывут по долине" class="absolute inset-0 size-full object-cover"></video>
        <div x-show="step !== 2 || videoFailed" aria-hidden="true" class="pointer-events-none absolute inset-0 bg-linear-to-t from-slate-950/80 via-transparent to-slate-950/10"></div>

        <div x-show="step === 0" class="absolute inset-0 flex flex-col justify-center gap-5 p-5 sm:p-7">
            <div class="ml-8 space-y-2 self-end">
                <p class="text-right text-xs font-medium text-white/70">Вы</p>
                <p class="rounded-2xl rounded-tr-sm border border-white/15 bg-linear-to-br from-indigo-500/90 to-violet-600/90 px-4 py-3 backdrop-blur-xl text-sm leading-relaxed text-white shadow-lg">Придумай промпт для уютного домика в горах на рассвете.</p>
            </div>
            <div class="mr-3 space-y-2">
                <p class="flex items-center gap-2 text-xs font-medium text-white/80"><x-icon name="sparkles" class="size-4 text-violet-300" />Искусственный интеллект</p>
                <div class="min-h-36 rounded-2xl rounded-tl-sm border border-white/20 bg-white/85 px-4 py-3 text-sm leading-relaxed text-slate-800 shadow-lg backdrop-blur-xl dark:bg-slate-950/65 dark:text-zinc-100">
                    <p aria-hidden="true"><span x-text="answer.slice(0, typed)">Уютный домик с тёплым светом в окнах. Вокруг — хвойный лес, горные вершины и утренний туман. Мягкий свет рассвета, кинематографичный кадр.</span><span x-show="playing && typed < answer.length" x-cloak class="ml-0.5 inline-block h-4 w-0.5 translate-y-0.5 bg-indigo-500"></span></p>
                    <p class="sr-only">Уютный домик с тёплым светом в окнах. Вокруг — хвойный лес, горные вершины и утренний туман. Мягкий свет рассвета, кинематографичный кадр.</p>
                </div>
            </div>
        </div>
        <div x-show="step > 0" x-cloak class="pointer-events-none absolute inset-x-0 top-0 flex items-center justify-between gap-3 p-4 sm:p-5">
            <span class="rounded-full border border-white/20 bg-slate-950/40 px-3 py-1.5 text-xs font-medium text-white backdrop-blur-sm" x-text="step === 1 ? 'Изображение готово' : 'Оживляем кадр'"></span>
        </div>
        <div x-show="step === 1 || videoFailed" x-cloak class="pointer-events-none absolute inset-x-0 bottom-0 space-y-2 p-5 text-white sm:p-6">
            <p class="text-xs font-medium tracking-widest text-white/70 uppercase" x-text="step === 1 ? 'Из слов — в изображение' : 'Из изображения — в движение'"></p>
            <p class="text-2xl font-semibold tracking-tight" x-text="step === 1 ? 'Место, которого ещё не было.' : 'А теперь представьте, что вы там.'"></p>
            <p x-show="videoFailed" role="status" class="text-sm text-white">Ролик не загрузился. Вы можете посмотреть исходную картинку.</p>
        </div>
    </div>
    <div class="space-y-4 p-5 sm:p-6">
        <p class="min-h-10 text-sm leading-relaxed text-slate-600 dark:text-slate-300" x-text="['Попросите текстовую модель подготовить промпт для вашей идеи.', 'Скопируйте промпт в генератор картинок и создайте свой первый кадр.', 'Нажмите «Сделать видео» у готовой картинки и опишите движение.'][step]">Попросите текстовую модель подготовить промпт для вашей идеи.</p>
        <p x-show="step === 2" x-cloak class="text-xs text-slate-600 dark:text-slate-300">Создано нейросетью из одного изображения.</p>
        <p class="text-xs leading-relaxed text-slate-500 dark:text-slate-400">Пример сценария. В сервисе вы выбираете модели и запускаете каждый шаг.</p>
    </div>
</div>
