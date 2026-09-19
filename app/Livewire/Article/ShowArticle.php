<?php

declare(strict_types=1);

namespace App\Livewire\Article;

use App\Models\Article;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Страница записки. Черновик и неизвестный адрес отвечают 404: до публикации
 * записка существует только для владельца.
 */
#[Layout('components.layouts.guest', ['wide' => true])]
final class ShowArticle extends Component
{
    public Article $article;

    public function mount(Article $article): void
    {
        abort_unless(boolean: $article->isPublished(), code: 404);

        $this->article = $article;
    }

    /**
     * Полный текст, собранный из разметки. Сырой HTML вырезается: разметку
     * вводит владелец, но она хранится текстом и приходит в том числе из MCP,
     * поэтому вырезание закрывает подстановку сценария в корне.
     */
    #[Computed]
    public function body(): string
    {
        return Str::markdown(string: $this->article->body, options: [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);
    }

    /**
     * Заголовок вкладки — заголовок самой записки: это опубликованный
     * владельцем текст, и правило про статический `#[Title]` его не касается
     * (см. «Логи и приватность» в `docs/rules.md`).
     */
    public function render(): View
    {
        return view('livewire.article.show-article')->title($this->article->title);
    }
}
