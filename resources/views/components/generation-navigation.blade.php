<nav aria-label="Генерация" class="fixed inset-x-0 bottom-0 z-40 grid grid-cols-4 gap-1 border-t border-zinc-200 bg-white/95 px-2 pt-1 pb-[max(0.25rem,env(safe-area-inset-bottom))] backdrop-blur-xl dark:border-zinc-700 dark:bg-zinc-900/95 lg:static lg:flex lg:shrink-0 lg:gap-1 lg:border-0 lg:bg-transparent lg:p-0 lg:backdrop-blur-none lg:dark:bg-transparent">
    @foreach ([['chats', 'Чаты', 'chat-bubble-left-right'], ['images', 'Изображения', 'photo'], ['videos', 'Видео', 'film'], ['audio', 'Аудио', 'musical-note']] as [$section, $label, $icon])
        <a href="{{ route($section.'.index') }}" wire:navigate @if (request()->routeIs($section.'.*')) aria-current="page" @endif @class([
            'flex h-11 flex-col items-center justify-center gap-0.5 rounded-xl px-1 py-1 text-[0.6875rem] font-medium leading-tight transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-500 lg:h-10 lg:flex-row lg:gap-2 lg:px-3 lg:py-2 lg:text-sm',
            'bg-indigo-50 text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300' => request()->routeIs($section.'.*'),
            'text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100' => ! request()->routeIs($section.'.*'),
        ])>
            <x-icon :name="$icon" class="size-5 shrink-0" />
            <span class="truncate">{{ $label }}</span>
        </a>
    @endforeach
</nav>
