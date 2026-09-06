<?php

declare(strict_types=1);

namespace App\Livewire\App;

use App\Actions\Auth\UpdateProfile;
use App\Data\Auth\ProfileData;
use App\Models\User;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Validate;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Мой профиль')]
final class EditProfile extends Component
{
    #[Validate('required|string|min:2|max:255', as: 'имя')]
    public string $name = '';

    public bool $saved = false;

    private User $account;

    public function boot(Guard $guard): void
    {
        $account = $guard->user();
        abort_unless(boolean: $account instanceof User && $account->hasCompletedProfile() && ! $account->isBlocked(), code: 403);
        $this->account = $account;
    }

    public function mount(): void
    {
        $this->name = (string) $this->account->name;
    }

    public function save(UpdateProfile $updateProfile): void
    {
        $this->saved = false;
        $this->name = trim($this->name);
        $this->validate();
        $updateProfile->handle(account: $this->account, data: new ProfileData(name: $this->name));
        $this->saved = true;
        $this->dispatch('account-updated');
    }

    public function render(): View
    {
        return view(view: 'livewire.app.edit-profile', data: ['email' => $this->account->email]);
    }
}
