<?php

declare(strict_types=1);

namespace App\Livewire\Legal;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.guest', ['wide' => true])]
#[Title('Политика в отношении обработки персональных данных')]
final class PersonalData extends Component
{
    public function render(): View
    {
        return view('livewire.legal.personal-data');
    }
}
