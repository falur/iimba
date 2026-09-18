<nav aria-label="Генерация" class="fixed inset-x-0 bottom-0 z-40 grid grid-cols-3 gap-1 border-t border-zinc-200 bg-white/95 px-3 pt-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] backdrop-blur-xl dark:border-zinc-700 dark:bg-zinc-900/95 lg:static lg:flex lg:shrink-0 lg:gap-1 lg:border-0 lg:bg-transparent lg:p-0 lg:backdrop-blur-none lg:dark:bg-transparent">
    @foreach ([['chats', 'Чаты', 'chat-bubble-left-right'], ['images', 'Изображения', 'photo'], ['videos', 'Видео', 'film']] as [$section, $label, $icon])
        <a href="{{ route($section.'.index') }}" wire:navigate @if (request()->routeIs($section.'.*')) aria-current="page" @endif @class([
            'flex min-h-12 flex-col items-center justify-center gap-1 rounded-xl px-3 py-2 text-xs font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-500 lg:min-h-10 lg:flex-row lg:gap-2 lg:text-sm',
            'bg-indigo-50 text-indigo-700 dark:bg-indigo-500/15 dark:text-indigo-300' => request()->routeIs($section.'.*'),
            'text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100' => ! request()->routeIs($section.'.*'),
        ])>
            <x-icon :name="$icon" class="size-5 shrink-0" />
            <span>{{ $label }}</span>
        </a>
    @endforeach
</nav>
