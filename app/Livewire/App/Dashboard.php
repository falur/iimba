<?php

declare(strict_types=1);

namespace App\Livewire\App;

use App\Support\Seo\Seo;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Кабинет. Наполняется в следующей фазе.
 */
#[Layout('components.layouts.app')]
#[Title('Кабинет')]
final class Dashboard extends Component
{
    public function render(Seo $seo): View
    {
        $seo->make(
            title: 'Кабинет — ИИмба',
            description: 'Личный кабинет ИИмбы.',
            keywords: 'кабинет ИИмбы',
            robots: 'noindex,follow',
            canonical: null,
            og: null,
            twitter: null,
        );

        return view('livewire.app.dashboard');
    }
}
