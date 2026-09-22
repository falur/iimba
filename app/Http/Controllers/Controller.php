<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Contracts\Auth\Guard;

abstract class Controller
{
    /**
     * Аккаунт текущего запроса. Маршруты контроллеров закрыты middleware `auth`,
     * поэтому отсутствие аккаунта здесь — не отказ пользователю, а рассогласование
     * маршрута с его защитой.
     */
    protected function account(Guard $guard): User
    {
        $account = $guard->user();

        if (! $account instanceof User) {
            abort(403);
        }

        return $account;
    }
}
