<nav aria-label="Создавайте изображения с ИИ" class="landing-photo-collage relative isolate grid grid-cols-3 gap-4 px-2 py-3 sm:gap-6">
    <a href="{{ route('images.index') }}" wire:navigate aria-label="Изображения — глянцевый портрет девушки в ярко-синих очках" class="landing-photo relative -rotate-3 overflow-hidden rounded-xl border border-white/30 bg-[#171a35] text-white shadow-lg shadow-slate-950/20 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-violet-400">
        <img src="{{ asset('landing-assets/landing/photo-portrait.webp') }}" alt="Глянцевый портрет девушки в ярко-синих очках" width="512" height="512" class="aspect-square w-full object-cover" />
        <div class="flex items-center justify-between gap-1 border-t border-white/10 px-2 py-3 sm:px-3"><span class="text-[9px] font-semibold sm:text-sm">Изображения</span><x-icon name="arrow-up-right" class="size-3.5 shrink-0 text-violet-300" /></div>
    </a>
    <a href="{{ route('images.index') }}" wire:navigate aria-label="Изображения — розовая светящаяся медуза в бирюзовой воде" class="landing-photo relative rotate-3 overflow-hidden rounded-xl border border-white/30 bg-[#171a35] text-white shadow-lg shadow-slate-950/20 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-violet-400">
        <img src="{{ asset('landing-assets/landing/photo-jellyfish.webp') }}" alt="Розовая светящаяся медуза в бирюзовой воде" width="512" height="512" class="aspect-square w-full object-cover" />
        <div class="flex items-center justify-between gap-1 border-t border-white/10 px-2 py-3 sm:px-3"><span class="text-[9px] font-semibold sm:text-sm">Изображения</span><x-icon name="arrow-up-right" class="size-3.5 shrink-0 text-violet-300" /></div>
    </a>
    <a href="{{ route('images.index') }}" wire:navigate aria-label="Изображения — астронавт среди фиолетовых цветов под бирюзовым небом" class="landing-photo relative rotate-3 overflow-hidden rounded-xl border border-white/30 bg-[#171a35] text-white shadow-lg shadow-slate-950/20 focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-violet-400">
        <img src="{{ asset('landing-assets/landing/photo-astronaut.webp') }}" alt="Астронавт среди фиолетовых цветов под бирюзовым небом" width="512" height="512" class="aspect-square w-full object-cover" />
        <div class="flex items-center justify-between gap-1 border-t border-white/10 px-2 py-3 sm:px-3"><span class="text-[9px] font-semibold sm:text-sm">Изображения</span><x-icon name="arrow-up-right" class="size-3.5 shrink-0 text-violet-300" /></div>
    </a>
</nav>
