<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Выход из аккаунта. Не Livewire-страница, поэтому обычный контроллер.
 */
final class LogoutController extends Controller
{
    public function __construct(
        private readonly StatefulGuard $guard,
    ) {}

    public function __invoke(Request $request): RedirectResponse
    {
        $this->guard->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
