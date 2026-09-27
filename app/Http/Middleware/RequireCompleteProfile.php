<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * До заполнения имени и получения согласий разделы сервиса недоступны:
 * с любого защищённого адреса человек попадает на шаг профиля.
 */
final class RequireCompleteProfile
{
    /**
     * Маршруты, доступные до заполнения профиля. Публичные страницы сайта
     * разделами сервиса не являются: их видно и без входа, поэтому вошедшему
     * они не могут быть закрыты — иначе половина регистрации отнимает то,
     * что открыто любому гостю. Служебные маршруты Livewire
     * обязательны: через них отправляется сама форма профиля, а панель Filament
     * ими же загружает файлы. Панель очередей относится к служебной части,
     * а не к разделам сервиса: в панель Filament администратор без профиля
     * попадает, и два входа в служебную часть не должны расходиться — первый
     * администратор создаётся развёртыванием и шага профиля ещё не проходил.
     *
     * Загрузку файла нельзя закрывать переадресацией: браузер ждёт от неё JSON
     * и на страницу профиля отвечает разбором HTML как JSON. Администратор
     * при этом видит не отказ, а молча несработавшую кнопку.
     *
     * @var array<int, string>
     */
    private const array ALLOWED_ROUTES = [
        'profile',
        'logout',
        'legal.personal-data',
        'legal.terms',
        'home',
        'tools.index',
        'tools.show',
        'articles.*',
        'prices',
        'contacts',
        '*livewire.update',
        '*livewire.upload-file',
        '*livewire.preview-file',
        'horizon.*',
    ];

    public function __construct(
        private readonly Guard $guard,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $this->guard->user();

        if (! $user instanceof User || $user->hasCompletedProfile()) {
            return $next($request);
        }

        if ($request->routeIs(...self::ALLOWED_ROUTES)) {
            return $next($request);
        }

        return redirect()->route('profile');
    }
}
