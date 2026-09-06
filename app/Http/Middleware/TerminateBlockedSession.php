<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Заблокированный аккаунт теряет доступ на первом же запросе: сессия завершается,
 * человек уходит на вход с сообщением о блокировке.
 */
final class TerminateBlockedSession
{
    public function __construct(
        private readonly StatefulGuard $guard,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $this->guard->user();

        if (! $user instanceof User || ! $user->isBlocked()) {
            return $next($request);
        }

        $this->guard->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()
            ->route('login')
            ->with(key: 'notice', value: 'Аккаунт заблокирован. По вопросам доступа напишите в поддержку.');
    }
}
