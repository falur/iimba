<div class="space-y-8 py-6 sm:py-10">
    <div class="space-y-5">
        <x-badge text="Из первых рук" color="indigo" light round />
        <h1 class="text-4xl font-semibold tracking-tight text-slate-950 dark:text-zinc-100 sm:text-6xl">Записки</h1>
    </div>

    @if ($articles->isEmpty())
        <div class="rounded-3xl border border-white/70 bg-white/65 p-6 leading-relaxed text-slate-700 shadow-xl shadow-indigo-950/5 backdrop-blur-2xl dark:border-white/20 dark:bg-slate-950/45 dark:text-zinc-300 sm:p-9">
            <p class="my-3">Пока ни одной записки не опубликовано. Загляните позже.</p>
        </div>
    @else
        <div class="grid grid-cols-1 gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($articles as $article)
                <a href="{{ route('articles.show', $article) }}" wire:navigate wire:key="article-{{ $article->id }}"
                   class="group flex flex-col overflow-hidden rounded-3xl border border-white/70 bg-white/65 shadow-xl shadow-indigo-950/5 backdrop-blur-2xl transition-transform hover:-translate-y-1 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-500 dark:border-white/20 dark:bg-slate-950/45">
                    @if ($article->previewCardUrl() !== null)
                        <img src="{{ $article->previewCardUrl() }}" alt="" width="800" height="450" loading="{{ $loop->first ? 'eager' : 'lazy' }}" @if ($loop->first) fetchpriority="high" @endif
                             class="aspect-video w-full object-cover">
                    @endif
                    <div class="flex flex-1 flex-col gap-3 p-6">
                        <h2 class="text-lg font-semibold text-slate-950 group-hover:text-indigo-600 dark:text-zinc-100 dark:group-hover:text-indigo-400">{{ $article->title }}</h2>
                        <p class="flex-1 text-sm leading-relaxed text-slate-600 dark:text-zinc-300">{{ $article->preview_text }}</p>
                        <p class="text-xs font-medium text-slate-500 dark:text-zinc-400">{{ $article->published_at?->translatedFormat('j F Y') }}</p>
                    </div>
                </a>
            @endforeach
        </div>

        {{ $articles->links('pagination::tailwind') }}
    @endif
</div>
