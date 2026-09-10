<?php

declare(strict_types=1);

namespace App\Livewire;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.guest')]
#[Title('Агрегатор нейросетей')]
final class Home extends Component
{
    public function render(): View
    {
        return view('livewire.home');
    }
}
