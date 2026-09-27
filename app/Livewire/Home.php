<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Models\Article;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.guest')]
#[Title('Мультимедиа-студия с нейросетями')]
final class Home extends Component
{
    public function render(): View
    {
        $latestArticles = Article::query()
            ->whereNotNull('published_at')
            ->with('media')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit(3)
            ->get();

        return view(view: 'livewire.home', data: ['latestArticles' => $latestArticles]);
    }
}
