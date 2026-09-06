<?php

declare(strict_types=1);

namespace App\Livewire\App;

use App\Models\User;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

final class AccountHeader extends Component
{
    #[On('account-updated')]
    public function render(Guard $guard): View
    {
        $account = $guard->user();
        abort_unless(boolean: $account instanceof User && ! $account->isBlocked(), code: 403);
        $account->refresh();

        return view(view: 'livewire.app.account-header', data: [
            'name' => $account->name ?? $account->email,
            'balance' => $account->availableBalance(),
        ]);
    }
}
