@props(['chats', 'selectedChatId' => null])

@if ($chats->isNotEmpty())
    <nav aria-label="Последние чаты" class="mt-8 w-full max-w-2xl shrink-0 text-left lg:hidden">
        <h3 class="mb-2 text-sm font-semibold text-slate-900 dark:text-zinc-100">Последние чаты</h3>
        <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
            @foreach ($chats->take(5) as $chat)
                <a href="{{ route('chats.show', ['chat' => $chat->id]) }}" wire:navigate wire:key="recent-chat-{{ $chat->id }}"
                    @if ($chat->id === $selectedChatId) aria-current="page" @endif class="flex items-center gap-3 rounded-xl px-3 py-3 hover:bg-indigo-50 dark:hover:bg-zinc-800">
                    <x-icon name="chat-bubble-left-right" class="size-5 shrink-0 text-indigo-400" />
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-medium">{{ $chat->title }}</span>
                        <span class="mt-1 block truncate text-xs text-slate-500 dark:text-zinc-400">{{ $chat->chatModel->displayName() }}</span>
                    </span>
                    <span class="shrink-0 text-xs text-slate-500 dark:text-zinc-400">{{ ($chat->last_message_at ?? $chat->created_at)->format('d.m') }}</span>
                </a>
            @endforeach
        </div>
    </nav>
@endif
