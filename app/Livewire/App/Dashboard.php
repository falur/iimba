<?php

declare(strict_types=1);

namespace App\Livewire\App;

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
    public function render(): View
    {
        return view('livewire.app.dashboard');
    }
}
