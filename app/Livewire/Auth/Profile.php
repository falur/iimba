<?php

declare(strict_types=1);

namespace App\Livewire\Auth;

use App\Actions\Auth\CompleteProfile;
use App\Data\Auth\ProfileData;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * Шаг профиля: имя и два обязательных подтверждения. Пока он не пройден,
 * разделы сервиса закрыты.
 */
#[Layout('components.layouts.guest')]
#[Title('Профиль')]
final class Profile extends Component
{
    #[Validate('required|string|min:2|max:255', as: 'имя')]
    public string $name = '';

    #[Validate('accepted', as: 'согласие на обработку персональных данных')]
    public bool $personalDataAccepted = false;

    #[Validate('accepted', as: 'принятие условий использования')]
    public bool $termsAccepted = false;

    /**
     * Заполнившему профиль этот шаг не нужен.
     */
    public function mount(): ?RedirectResponse
    {
        $user = Auth::user();

        if ($user instanceof User && $user->hasCompletedProfile()) {
            return redirect()->route('app');
        }

        $this->name = $user instanceof User ? (string) $user->name : '';

        return null;
    }

    public function save(): RedirectResponse
    {
        $this->validate();

        $user = Auth::user();

        if (! $user instanceof User) {
            return redirect()->route('login');
        }

        CompleteProfile::run($user, new ProfileData(name: $this->name));

        return redirect()->route('app');
    }

    public function render(): View
    {
        return view('livewire.auth.profile');
    }
}
