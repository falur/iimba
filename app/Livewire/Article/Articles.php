<?php

declare(strict_types=1);

namespace App\Livewire\Article;

use App\Models\Article;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Публичный перечень записок. Показывает только опубликованные и по убыванию
 * даты публикации: черновик — состояние владельца, читателю его не видно.
 */
#[Layout('components.layouts.guest', ['wide' => true])]
#[Title('Записки')]
final class Articles extends Component
{
    use WithPagination;

    /** Сколько карточек на странице перечня. */
    public const int PER_PAGE = 12;

    public function render(): View
    {
        $articles = Article::query()
            ->whereNotNull('published_at')
            ->with('media')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        return view(view: 'livewire.article.articles', data: ['articles' => $articles]);
    }
}
