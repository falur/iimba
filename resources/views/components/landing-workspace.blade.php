<section aria-labelledby="creative-workspace" class="relative isolate overflow-hidden rounded-3xl border border-white/60 bg-[#f1eef8] shadow-2xl shadow-indigo-950/10 dark:border-white/10 dark:bg-[#171627]">
    <div class="space-y-3 px-5 pt-6 sm:px-6">
        <p class="flex items-center gap-2 text-xs font-semibold tracking-widest text-violet-600 uppercase dark:text-violet-300"><x-icon name="sparkles" class="size-4" />Территория творчества</p>
        <h2 id="creative-workspace" class="text-3xl font-semibold leading-tight tracking-tight text-slate-950 dark:text-white">Ваша студия.<br>Ваши правила.</h2>
        <p class="max-w-sm text-sm leading-relaxed text-slate-600 dark:text-slate-400">Начните с мысли, своего кадра или любимого звука. Создавайте, меняйте, пробуйте новое.</p>
    </div>

    <figure aria-label="Творческий рабочий стол: заметка со сценарием, музыкальная обложка, видеокадр и звуковая дорожка" class="relative mx-3 mt-5 h-100 sm:mx-5 sm:h-108">
        <svg aria-hidden="true" class="pointer-events-none absolute inset-0 size-full text-violet-400/25" width="100%" height="100%">
            <defs><pattern id="landing-workspace-dots" width="18" height="18" patternUnits="userSpaceOnUse"><circle cx="1" cy="1" r="1" fill="currentColor" /></pattern></defs>
            <rect width="100%" height="100%" fill="url(#landing-workspace-dots)" />
        </svg>

        <div class="absolute left-[3%] top-4 z-10 w-[55%] -rotate-6 rounded-xl border border-amber-200 bg-[#fff4d1] p-3 text-[#5b4931] shadow-xl shadow-slate-950/10 sm:p-4">
            <p class="flex items-center gap-1.5 text-[10px] font-semibold tracking-widest uppercase"><x-icon name="pencil-square" class="size-3.5" />Набросок сценария</p>
            <p class="mt-3 text-sm font-semibold leading-snug">А если город<br>умеет мечтать?</p>
            <p class="mt-2 text-[11px] leading-relaxed">Ночь. Свет в окнах.<br>Начало истории.</p>
            <div aria-hidden="true" class="mt-3 h-px w-2/3 bg-amber-800/15"></div>
        </div>

        <div class="absolute right-[3%] top-12 z-20 h-60 w-[51%] rotate-6 overflow-hidden rounded-xl bg-[#4d36c5] text-white shadow-2xl shadow-indigo-950/30 sm:h-64">
            <svg aria-hidden="true" viewBox="0 0 210 260" preserveAspectRatio="xMidYMid slice" class="absolute inset-0 size-full" fill="none">
                <rect width="210" height="260" fill="#4d36c5" />
                <circle cx="167" cy="126" r="72" fill="#ffa978" />
                <circle cx="167" cy="126" r="48" fill="#f78697" />
                <circle cx="167" cy="126" r="25" fill="#db73b0" />
                <path d="M-25 230L96 133L222 258H-25Z" fill="#201851" />
                <path d="M-25 236L96 155L208 260M-25 250L96 177L180 260M20 260L96 199L153 260" stroke="#8a77ea" stroke-width="1" />
                <path d="M33 80V96M25 88H41M178 28V38M173 33H183" stroke="#d8f5ad" stroke-width="2" />
                <circle cx="68" cy="114" r="2" fill="#d8f5ad" />
            </svg>
            <div class="relative space-y-4 p-3 sm:p-4">
                <span class="text-[9px] font-medium tracking-[0.2em] text-white/70">ОБЛОЖКА / VOL. 01</span>
                <div><p class="text-2xl font-black leading-none tracking-tight sm:text-3xl">ПОСЛЕ<br>ПОЛУНОЧИ</p><p class="mt-2 text-[9px] tracking-widest text-white/70">МУЗЫКА ВНУТРИ</p></div>
            </div>
        </div>

        <div class="absolute left-[2%] top-48 z-30 w-[61%] -rotate-3 overflow-hidden rounded-xl border-4 border-white bg-white shadow-xl shadow-slate-950/20 sm:top-52">
            <div class="relative h-32 overflow-hidden sm:h-36">
                <img src="{{ asset('landing-assets/landing/mountain-cabin.webp') }}" alt="Горный пейзаж с уютным домиком — пример кадра для будущего видео" width="1600" height="900" loading="lazy" class="size-full object-cover" />
                <div aria-hidden="true" class="absolute inset-0 bg-linear-to-t from-slate-950/60 to-transparent"></div>
                <span class="absolute top-2 left-2 flex items-center gap-1.5 rounded-md bg-slate-950/60 px-2 py-1 text-[10px] font-medium text-white"><x-icon name="film" class="size-3.5" />Оживите кадр</span>
            </div>
            <div aria-hidden="true" class="flex items-center justify-between px-2 py-1.5 text-[9px] font-medium text-slate-500"><span>ВИДЕОЭСКИЗ</span><span>16:9</span></div>
        </div>

        <div class="absolute bottom-2 right-[2%] z-40 w-[65%] rotate-3 rounded-xl border border-lime-200 bg-[#dff3b4] px-3 py-3 text-[#30594e] shadow-xl shadow-slate-950/15 sm:bottom-3 sm:px-4">
            <p class="flex items-center justify-between gap-2 text-[10px] font-semibold"><span class="flex items-center gap-1.5"><x-icon name="musical-note" class="size-3.5" />Звук настроения</span><span class="font-normal opacity-60">Аудио</span></p>
            <svg aria-hidden="true" viewBox="0 0 220 40" class="mt-2 h-8 w-full" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round">
                <path d="M4 17V23M14 12V28M24 6V34M34 15V25M44 3V37M54 9V31M64 16V24M74 2V38M84 8V32M94 13V27M104 4V36M114 1V39M124 9V31M134 15V25M144 3V37M154 8V32M164 13V27M174 6V34M184 14V26M194 9V31M204 16V24M214 18V22" />
            </svg>
        </div>
    </figure>

    <div class="space-y-4 px-5 pb-6 pt-4 sm:px-6">
        <p class="text-sm leading-relaxed text-slate-600 dark:text-slate-400">Тексты, изображения, видео и аудио — материалы для ваших собственных историй.</p>
        <a href="{{ route('app') }}" wire:navigate class="flex items-center justify-between gap-3 rounded-xl bg-violet-600 px-4 py-3 text-sm font-semibold text-white transition-colors hover:bg-violet-500 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-violet-500 motion-reduce:transition-none">Начать творить<x-icon name="arrow-up-right" class="size-5" /></a>
    </div>
</section>
