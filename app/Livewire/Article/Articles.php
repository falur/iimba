<?php

declare(strict_types=1);

namespace App\Livewire\Article;

use App\Models\Article;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Публичный перечень записок. Показывает только опубликованные и по убыванию
 * даты публикации: черновик — состояние владельца, читателю его не видно.
 */
#[Layout('components.layouts.guest', ['wide' => true])]
#[Title('Записки')]
final class Articles extends Component
{
    /** Сколько карточек на странице перечня. */
    public const int PER_PAGE = 12;

    #[Locked]
    public int $page = 1;

    public function mount(Request $request): void
    {
        $this->page = (int) ($request->query('page') ?? 1);
    }

    public function render(): View
    {
        $articles = Article::query()
            ->whereNotNull('published_at')
            ->with('media')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(perPage: self::PER_PAGE, page: $this->page);

        abort_if(boolean: $this->page > 1 && $articles->isEmpty(), code: 404);

        return view(view: 'livewire.article.articles', data: ['articles' => $articles]);
    }
}
