<nav aria-label="Создавайте с ИИ: чаты, видео и аудио" class="landing-photo-collage relative isolate grid grid-cols-3 gap-4 px-2 py-3 sm:gap-6">
    <a href="{{ route('chats.index') }}" wire:navigate aria-label="Чаты — идеи, тексты и сценарии" class="landing-photo relative -rotate-3 overflow-hidden rounded-xl border border-white/30 bg-[#171a35] text-white shadow-lg shadow-slate-950/20 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-indigo-400">
        <div aria-hidden="true" class="flex h-36 flex-col gap-2 bg-linear-to-br from-indigo-500/30 via-violet-500/10 to-transparent p-2.5 sm:h-40 sm:p-3">
            <span class="flex items-center gap-1.5 text-[9px] font-medium tracking-widest text-indigo-200"><x-icon name="sparkles" class="size-3" />ИИМБА</span>
            <div class="self-end rounded-lg rounded-tr-sm bg-indigo-500 px-2 py-1.5 text-[9px] leading-snug sm:text-[11px]">Нужна идея</div>
            <div class="rounded-lg rounded-tl-sm border border-white/10 bg-white/10 px-2 py-1.5 text-[9px] leading-snug text-indigo-100 sm:text-[11px]">Начнём с мечты…<span class="mt-2 flex gap-1"><span class="size-1 rounded-full bg-indigo-300"></span><span class="size-1 rounded-full bg-indigo-300/70"></span><span class="size-1 rounded-full bg-indigo-300/40"></span></span></div>
        </div>
        <div class="flex items-center justify-between gap-1 border-t border-white/10 px-2.5 py-3 sm:px-3"><span class="text-xs font-semibold sm:text-sm">Чаты</span><x-icon name="arrow-up-right" class="size-3.5 text-indigo-300" /></div>
    </a>

    <a href="{{ route('videos.index') }}" wire:navigate aria-label="Видео — создайте ролик или оживите кадр" class="landing-photo relative rotate-3 overflow-hidden rounded-xl border border-white/30 bg-[#171a35] text-white shadow-lg shadow-slate-950/20 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-rose-400">
        <div aria-hidden="true" class="relative h-36 overflow-hidden sm:h-40">
            <img src="{{ asset('landing-assets/landing/mountain-cabin.webp') }}" alt="" width="1600" height="900" loading="lazy" class="size-full object-cover" />
            <div class="absolute inset-0 bg-linear-to-t from-slate-950/90 via-slate-950/10 to-transparent"></div>
            <span class="absolute left-2 top-2 rounded bg-slate-950/60 px-1.5 py-1 text-[9px] font-medium tracking-widest text-white/90">ИИ-ВИДЕО</span>
            <span class="absolute left-1/2 top-1/2 flex size-11 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full border border-white/60 bg-white/20 shadow-lg backdrop-blur-sm sm:size-12">
                <svg viewBox="0 0 24 24" class="size-6 text-white" fill="currentColor"><path d="M8 5.5a1 1 0 0 1 1.5-.86l10 6a1 1 0 0 1 0 1.72l-10 6A1 1 0 0 1 8 17.5z" /></svg>
            </span>
            <div class="absolute inset-x-2.5 bottom-3 space-y-2">
                <div class="flex items-center justify-between gap-1 font-mono text-[9px] tabular-nums text-white/90"><span>00:03</span><span class="text-white/60">00:08</span></div>
                <div class="h-1 rounded-full bg-white/30">
                    <div class="relative h-full w-2/5 rounded-full bg-rose-300"><span class="absolute right-0 top-1/2 size-2 -translate-y-1/2 rounded-full bg-white shadow-sm"></span></div>
                </div>
            </div>
        </div>
        <div class="flex items-center justify-between gap-1 border-t border-white/10 px-2.5 py-3 sm:px-3"><span class="text-xs font-semibold sm:text-sm">Видео</span><x-icon name="arrow-up-right" class="size-3.5 text-rose-300" /></div>
    </a>

    <a href="{{ route('audio.index') }}" wire:navigate aria-label="Аудио — озвучка, музыка и звуковые эффекты" class="landing-photo relative -rotate-3 overflow-hidden rounded-xl border border-white/30 bg-[#171a35] text-white shadow-lg shadow-slate-950/20 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-lime-300">
        <div aria-hidden="true" class="relative flex h-36 flex-col justify-between overflow-hidden bg-linear-to-br from-teal-500/25 via-lime-400/10 to-transparent p-2.5 sm:h-40 sm:p-3">
            <span class="flex items-center gap-1.5 text-[9px] font-medium tracking-widest text-lime-200"><x-icon name="musical-note" class="size-3" />ВАШ ЗВУК</span>
            <svg viewBox="0 0 160 60" class="w-full text-lime-300" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round">
                <path d="M5 26V34M15 20V40M25 12V48M35 23V37M45 7V53M55 16V44M65 25V35M75 3V57M85 13V47M95 20V40M105 8V52M115 16V44M125 23V37M135 12V48M145 22V38M155 27V33" />
            </svg>
            <p class="text-[10px] font-medium leading-snug text-lime-100 sm:text-xs">Голос. Музыка.<br>Настроение.</p>
        </div>
        <div class="flex items-center justify-between gap-1 border-t border-white/10 px-2.5 py-3 sm:px-3"><span class="text-xs font-semibold sm:text-sm">Аудио</span><x-icon name="arrow-up-right" class="size-3.5 text-lime-300" /></div>
    </a>
</nav>
