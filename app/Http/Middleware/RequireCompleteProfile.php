<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * До заполнения имени и получения согласий разделы сервиса недоступны:
 * с любого защищённого адреса человек попадает на шаг профиля.
 */
final class RequireCompleteProfile
{
    /**
     * Маршруты, доступные до заполнения профиля. Служебный маршрут Livewire
     * обязателен: через него отправляется сама форма профиля.
     *
     * @var array<int, string>
     */
    private const array ALLOWED_ROUTES = [
        'profile',
        'logout',
        'legal.personal-data',
        'legal.terms',
        'home',
        '*livewire.update',
    ];

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (! $user instanceof User || $user->hasCompletedProfile()) {
            return $next($request);
        }

        if ($request->routeIs(...self::ALLOWED_ROUTES)) {
            return $next($request);
        }

        return redirect()->route('profile');
    }
}
