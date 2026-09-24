<div class="mx-auto max-w-3xl space-y-6">
    <x-button class="dark:text-zinc-300! dark:[&_svg]:text-zinc-300! dark:hover:bg-zinc-800!" :href="route('app')" wire:navigate text="Личный кабинет" icon="arrow-left" flat color="zinc" />
    <div>
        <h1 class="text-3xl font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">История транзакций</h1>
        <p class="mt-3 text-sm text-zinc-600 dark:text-zinc-400">Пополнения, списания за генерации, уточнения по сверке, корректировки баланса, возвраты средств и удержанные при них комиссии платёжного сервиса.</p>
    </div>
    <x-card round="2xl" bordered paddingless>
        <ul class="divide-y divide-zinc-100 dark:divide-zinc-700">
            @forelse ($operations as $operation)
                @php($message = $operation->subject)
                <li wire:key="operation-{{ $operation->id }}" class="flex items-start justify-between gap-4 p-5 sm:p-6">
                    <div class="min-w-0 space-y-1">
                        @if ($operation->type->refersToGeneration())
                            @if ($message instanceof \App\Models\ChatMessage && $message->chat?->user_id === $accountId)
                                <a href="{{ route('chats.show', ['chat' => $message->chat_id]) }}" wire:navigate class="block truncate font-medium text-indigo-600 dark:text-indigo-300">{{ $message->chat->title }} · ответ №{{ $message->id }}</a>
                            @elseif ($message instanceof \App\Models\ImageGeneration && $message->user_id === $accountId)
                                <a href="{{ route('images.show', ['generation' => $message->id]) }}" wire:navigate class="block truncate font-medium text-indigo-600 dark:text-indigo-300">Изображение · генерация №{{ $message->id }}</a>
                            @elseif ($message instanceof \App\Models\VideoGeneration && $message->user_id === $accountId)
                                <a href="{{ route('videos.show', ['generation' => $message->id]) }}" wire:navigate class="block truncate font-medium text-indigo-600 dark:text-indigo-300">Видео · генерация №{{ $message->id }}</a>
                            @elseif ($message instanceof \App\Models\AudioGeneration && $message->user_id === $accountId)
                                <a href="{{ route('audio.show', ['generation' => $message->id]) }}" wire:navigate class="block truncate font-medium text-indigo-600 dark:text-indigo-300">{{ $message->kind->label() }} · генерация №{{ $message->id }}</a>
                            @else
                                <p class="font-medium text-zinc-900 dark:text-zinc-100">Генерация недоступна</p>
                            @endif
                        @else
                            <p class="font-medium text-zinc-900 dark:text-zinc-100">{{ $operation->type->label() }}</p>
                        @endif
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $operation->created_at?->timezone('Europe/Moscow')->format('d.m.Y H:i') }} МСК</p>
                        @if ($operation->type->refersToGeneration())
                            <p class="text-sm text-zinc-500 dark:text-zinc-400">{{ $operation->type->label() }}</p>
                        @endif
                    </div>
                    <p @class(['shrink-0 text-sm font-semibold tabular-nums', 'text-emerald-700 dark:text-emerald-400' => $operation->direction === \App\Enums\BalanceOperationDirection::Plus, 'text-zinc-900 dark:text-zinc-100' => $operation->direction === \App\Enums\BalanceOperationDirection::Minus])>
                        {{ $operation->direction === \App\Enums\BalanceOperationDirection::Plus ? '+' : '' }}{{ \App\Support\Money::format($operation->signedAmount()) }}
                    </p>
                </li>
            @empty
                <li class="px-6 py-14 text-center text-sm text-zinc-500 dark:text-zinc-400">Транзакций пока нет. Здесь появится история изменений вашего баланса.</li>
            @endforelse
        </ul>
    </x-card>
    {{ $operations->links() }}
</div>
