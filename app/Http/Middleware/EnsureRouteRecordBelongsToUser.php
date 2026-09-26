<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Contracts\BelongsToUser;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Чужая запись в адресе страницы — то же, что несуществующая: маршрут
 * отвечает «не найдено» и содержимого не отдаёт.
 *
 * Проверка стоит здесь, а не только на самой странице, из-за отложенности:
 * страницы разделов генерации отвечают скелетоном, а `mount()` выполняется
 * вторым запросом, и отказ из него приходит уже в ответ на догрузку —
 * браузер остаётся с пустой страницей вместо страницы отказа. Маршрут же
 * разбирает адрес до заглушки, поэтому отказ виден сразу и выглядит так же,
 * как у несуществующего идентификатора.
 *
 * Проверку владельца на самой странице это не отменяет: за авторизацию
 * отвечает точка входа, и её собственная проверка остаётся на месте.
 */
final class EnsureRouteRecordBelongsToUser
{
    public function __construct(
        private readonly Guard $guard,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $this->guard->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        foreach ($request->route()?->parameters() ?? [] as $parameter) {
            if ($parameter instanceof BelongsToUser && ! $parameter->belongsToUser($user)) {
                abort(404);
            }
        }

        return $next($request);
    }
}
