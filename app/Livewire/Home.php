<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Models\User;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.guest')]
#[Title('Агрегатор нейросетей')]
final class Home extends Component
{
    /**
     * Вошедшему с заполненным профилем стартовая страница не нужна.
     */
    public function mount(Guard $guard): ?RedirectResponse
    {
        $user = $guard->user();

        if ($user instanceof User && $user->hasCompletedProfile()) {
            return redirect()->route('app');
        }

        return null;
    }

    public function render(): View
    {
        return view('livewire.home');
    }
}
